#!/usr/bin/env python3
import base64
import json
import mimetypes
import re
import shlex
import shutil
import socket
import subprocess
import sys
import time
import urllib.request
import webbrowser
import xml.etree.ElementTree as ET
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from urllib.parse import parse_qs, quote, urlparse

APP_NAME = "PG Project Hub"
APP_SLUG = "pg-project-hub"
APP_VERSION = "1.3.0"
DEFAULT_PORT = 8090
OPENCODE_WEB_PORT = 4096
STATE_FILENAME = ".project_hub.json"
MEDIA_DIRNAME = ".project_hub_media"

CONFIG_DIR = Path.home() / ".config" / APP_SLUG
CONFIG_FILE = CONFIG_DIR / "config.json"

IGNORE_DIRS = {
    ".git", ".svn", ".hg", ".vscode", ".idea", "dist", "build", "target",
    "__pycache__", "node_modules", "vendor", ".venv", "venv", "capturas", "screenshots",
    MEDIA_DIRNAME
}


def load_config() -> dict:
    default_projects = Path.home() / "Proyectos"
    if not default_projects.exists():
        default_projects = Path.home()

    cfg = {
        "projects_dir": str(default_projects),
        "port": DEFAULT_PORT,
        "ai_cli_command": "opencode-web",
        "ai_cli_cwd_mode": "project",
        "editor_command": "auto",
    }
    if CONFIG_FILE.exists():
        try:
            saved = json.loads(CONFIG_FILE.read_text(encoding="utf-8"))
            cfg.update(saved)
        except Exception:
            pass
    return cfg


def save_config(new_cfg: dict) -> dict:
    CONFIG_DIR.mkdir(parents=True, exist_ok=True)
    current = load_config()
    current.update(new_cfg)
    CONFIG_FILE.write_text(json.dumps(current, indent=2, ensure_ascii=False), encoding="utf-8")
    return current


def pick_directory_dialog(initial_dir: str) -> str:
    if shutil.which("zenity"):
        res = subprocess.run(
            ["zenity", "--file-selection", "--directory", f"--filename={initial_dir}/", "--title=Seleccionar carpeta de proyectos"],
            capture_output=True, text=True
        )
        if res.returncode == 0 and res.stdout.strip():
            return res.stdout.strip()
    elif shutil.which("kdialog"):
        res = subprocess.run(
            ["kdialog", "--getexistingdirectory", initial_dir],
            capture_output=True, text=True
        )
        if res.returncode == 0 and res.stdout.strip():
            return res.stdout.strip()
    return ""


def detect_git_branch(project_dir: Path) -> str:
    git_head = project_dir / ".git" / "HEAD"
    if git_head.exists():
        try:
            content = git_head.read_text(encoding="utf-8").strip()
            if content.startswith("ref: refs/heads/"):
                return content.replace("ref: refs/heads/", "")
            return content[:7]
        except Exception:
            pass
    return ""


def detect_project_metadata(project_dir: Path) -> dict:
    info = {
        "version": "",
        "stack": "Proyecto",
        "branch": detect_git_branch(project_dir),
    }

    pkg_json = project_dir / "package.json"
    if pkg_json.exists():
        try:
            data = json.loads(pkg_json.read_text(encoding="utf-8"))
            info["stack"] = "Node / JS"
            if data.get("version"):
                info["version"] = str(data["version"]).strip()
                return info
        except Exception:
            pass

    composer_json = project_dir / "composer.json"
    if composer_json.exists():
        try:
            data = json.loads(composer_json.read_text(encoding="utf-8"))
            info["stack"] = "PHP"
            if data.get("version"):
                info["version"] = str(data["version"]).strip()
                return info
        except Exception:
            pass

    pyproject = project_dir / "pyproject.toml"
    if pyproject.exists():
        try:
            content = pyproject.read_text(encoding="utf-8")
            info["stack"] = "Python"
            m = re.search(r'(?m)^version\s*=\s*["\']([^"\']+)["\']', content)
            if m:
                info["version"] = m.group(1).strip()
                return info
        except Exception:
            pass

    cargo = project_dir / "Cargo.toml"
    if cargo.exists():
        try:
            content = cargo.read_text(encoding="utf-8")
            info["stack"] = "Rust"
            m = re.search(r'(?m)^version\s*=\s*["\']([^"\']+)["\']', content)
            if m:
                info["version"] = m.group(1).strip()
                return info
        except Exception:
            pass

    xml_candidates = list(project_dir.glob("*.xml")) + list(project_dir.glob("*/*.xml"))
    for xml_path in sorted(xml_candidates, key=lambda p: (len(p.parts), p.stem != project_dir.name)):
        try:
            tree = ET.parse(xml_path)
            root = tree.getroot()
            version_el = root.find("version")
            if version_el is not None and version_el.text:
                info["version"] = version_el.text.strip()
                ext_type = root.attrib.get("type", "").strip()
                info["stack"] = ext_type.capitalize() if ext_type else "XML / Web"
                return info
        except Exception:
            continue

    version_file = project_dir / "VERSION"
    if version_file.exists():
        try:
            ver = version_file.read_text(encoding="utf-8").strip().splitlines()[0]
            if ver:
                info["version"] = ver.lstrip("vV")
                return info
        except Exception:
            pass

    if info["branch"] and shutil.which("git"):
        info["stack"] = "Git Repo"
        try:
            res = subprocess.run(
                ["git", "-C", str(project_dir), "describe", "--tags", "--abbrev=0"],
                capture_output=True, text=True, timeout=1.5
            )
            if res.returncode == 0 and res.stdout.strip():
                info["version"] = res.stdout.strip().lstrip("vV")
                return info
        except Exception:
            pass

    return info


def scan_projects(projects_dir_str: str) -> list:
    base = Path(projects_dir_str).expanduser()
    projects = []
    if not base.exists() or not base.is_dir():
        return projects

    for item in sorted(base.iterdir(), key=lambda p: p.name.lower()):
        if not item.is_dir() or item.name.startswith(".") or item.name in IGNORE_DIRS:
            continue

        meta = detect_project_metadata(item)
        state_file = item / STATE_FILENAME

        state_data = {
            "status": "estable",
            "ai_url": "",
            "notes": "",
            "tasks": [],
            "custom_version": "",
        }

        if state_file.exists():
            try:
                saved = json.loads(state_file.read_text(encoding="utf-8"))
                if "gemini_url" in saved and not saved.get("ai_url"):
                    saved["ai_url"] = saved["gemini_url"]
                state_data.update(saved)
            except Exception:
                pass

        tasks = state_data.get("tasks", [])
        legacy_notes = (state_data.get("notes") or "").strip()
        if not tasks and legacy_notes:
            tasks = [
                {"text": line.lstrip("-•* ").strip(), "done": False}
                for line in legacy_notes.splitlines()
                if line.strip()
            ]

        media_dir = item / MEDIA_DIRNAME
        images = []
        if media_dir.is_dir():
            for img in sorted(media_dir.iterdir(), key=lambda p: p.stat().st_mtime):
                if img.is_file() and img.suffix.lower() in {".png", ".jpg", ".jpeg", ".webp", ".gif"}:
                    images.append({
                        "name": img.name,
                        "path": str(img),
                    })

        detected_version = meta["version"] or state_data.get("custom_version", "") or "1.0.0"
        try:
            mtime = item.stat().st_mtime
        except Exception:
            mtime = 0

        projects.append({
            "slug": item.name,
            "path": str(item),
            "version": detected_version,
            "stack": meta["stack"],
            "branch": meta["branch"],
            "status": state_data.get("status", "estable"),
            "ai_url": state_data.get("ai_url", ""),
            "tasks": tasks,
            "images": images,
            "mtime": mtime,
        })

    priority = {"bug": 0, "desarrollo": 1, "estable": 2}
    projects.sort(key=lambda x: (priority.get(x["status"], 3), x["slug"].lower()))
    return projects


def open_in_editor(folder_path: str, cfg: dict) -> tuple[bool, str]:
    folder = Path(folder_path).expanduser()
    if not folder.is_dir():
        return False, "La carpeta del proyecto no existe."

    preferred = cfg.get("editor_command", "auto").strip()
    candidates = ["code", "codium", "cursor", "zed", "subl", "gedit", "kate"]
    if preferred and preferred != "auto":
        candidates = [preferred] + [c for c in candidates if c != preferred]

    for ed in candidates:
        bin_name = shlex.split(ed)[0]
        if shutil.which(bin_name):
            try:
                subprocess.Popen(shlex.split(ed) + [str(folder)], start_new_session=True)
                return True, f"Abierto en {bin_name}"
            except Exception:
                continue

    return False, "No se encontró un editor de código instalado (code, codium, cursor...)."


def resolve_cli_binary(bin_name: str) -> str:
    found = shutil.which(bin_name)
    if found:
        return found
    extra_paths = [
        Path.home() / ".opencode" / "bin" / bin_name,
        Path.home() / ".local" / "bin" / bin_name,
        Path("/usr/local/bin") / bin_name,
    ]
    for candidate in extra_paths:
        if candidate.exists() and candidate.is_file():
            return str(candidate)
    return ""


def is_port_open(port: int) -> bool:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as sock:
        sock.settimeout(0.35)
        return sock.connect_ex(("127.0.0.1", port)) == 0


def open_url_in_browser(url: str):
    if shutil.which("xdg-open"):
        subprocess.Popen(["xdg-open", url], start_new_session=True)
    else:
        webbrowser.open(url)


def copy_to_system_clipboard(text: str):
    if shutil.which("xclip"):
        subprocess.run(["xclip", "-selection", "clipboard"], input=text.encode("utf-8"), check=False)
    elif shutil.which("xsel"):
        subprocess.run(["xsel", "--clipboard", "--input"], input=text.encode("utf-8"), check=False)
    elif shutil.which("wl-copy"):
        subprocess.run(["wl-copy"], input=text.encode("utf-8"), check=False)


def launch_ai_assistant(prompt_text: str, project_path: str, cfg: dict) -> tuple[bool, str]:
    root_dir = Path(cfg.get("projects_dir", Path.home())).expanduser()
    cwd_mode = cfg.get("ai_cli_cwd_mode", "project")
    work_dir = project_path if (cwd_mode == "project" and Path(project_path).is_dir()) else str(root_dir)
    cli_cmd = cfg.get("ai_cli_command", "opencode-web").strip() or "opencode-web"

    Path("/tmp/pg_hub_last_prompt.txt").write_text(prompt_text, encoding="utf-8")
    copy_to_system_clipboard(prompt_text)

    # Modo interfaz web de OpenCode (usa 'serve' para no duplicar pestañas y crea sesión en el proyecto)
    if cli_cmd in ("opencode-web", "opencode web"):
        resolved_bin = resolve_cli_binary("opencode")
        if not resolved_bin:
            return False, "No se encontró 'opencode' en el sistema."

        target_folder = project_path if (project_path and Path(project_path).is_dir()) else work_dir
        base_web_url = f"http://127.0.0.1:{OPENCODE_WEB_PORT}"

        # 'opencode serve' levanta exactamente la misma interfaz web SIN abrir navegador propio
        if not is_port_open(OPENCODE_WEB_PORT):
            log_path = Path("/tmp/opencode_web.log")
            log_f = open(log_path, "w", encoding="utf-8")
            subprocess.Popen(
                [resolved_bin, "serve", "--port", str(OPENCODE_WEB_PORT), "--hostname", "127.0.0.1"],
                cwd=target_folder,
                start_new_session=True,
                stdout=log_f,
                stderr=subprocess.STDOUT,
            )
            for _ in range(40):
                if is_port_open(OPENCODE_WEB_PORT):
                    break
                time.sleep(0.15)

        encoded_dir = base64.urlsafe_b64encode(target_folder.encode("utf-8")).decode("ascii").rstrip("=")
        ui_url = f"{base_web_url}/{encoded_dir}/session"

        try:
            # 1. Crear sesión asociada exactamente al directorio del proyecto
            req = urllib.request.Request(
                f"{base_web_url}/session?directory={quote(target_folder)}",
                data=b"{}",
                headers={"Content-Type": "application/json"},
                method="POST",
            )
            with urllib.request.urlopen(req, timeout=2.5) as resp:
                if resp.status in (200, 201):
                    sess_data = json.loads(resp.read().decode("utf-8"))
                    sess_id = sess_data.get("id") or sess_data.get("sessionID")
                    if sess_id:
                        ui_url = f"{base_web_url}/{encoded_dir}/session/{sess_id}"
                        # 2. Enviar el prompt directamente a la sesión
                        msg_payload = json.dumps({
                            "parts": [{"type": "text", "text": prompt_text}]
                        }).encode("utf-8")
                        msg_req = urllib.request.Request(
                            f"{base_web_url}/session/{sess_id}/prompt_async?directory={quote(target_folder)}",
                            data=msg_payload,
                            headers={"Content-Type": "application/json"},
                            method="POST",
                        )
                        urllib.request.urlopen(msg_req, timeout=2.0)
        except Exception:
            pass

        # Abrir UNA única pestaña en el navegador
        open_url_in_browser(ui_url)
        return True, f"OpenCode Web abierto en {Path(target_folder).name}"

    # Modos de terminal para quienes prefieran CLI clásica
    quoted_prompt = shlex.quote(prompt_text)
    parts = shlex.split(cli_cmd)
    base_bin = parts[0]
    extra_args = " ".join(shlex.quote(a) for a in parts[1:])
    resolved_bin = resolve_cli_binary(base_bin)

    banner = 'echo "Prompt copiado al portapapeles (pega con Ctrl+Shift+V si hace falta)."; '

    if base_bin == "opencode":
        if resolved_bin:
            inner_cmd = f"cd {shlex.quote(work_dir)} && {banner}{shlex.quote(resolved_bin)} {extra_args} --prompt {quoted_prompt} || {shlex.quote(resolved_bin)} {extra_args}; exec bash"
        elif (Path(work_dir) / "lanzar-opencode.sh").exists():
            inner_cmd = f"cd {shlex.quote(work_dir)} && {banner}bash ./lanzar-opencode.sh; exec bash"
        else:
            return False, "No se encontró 'opencode' ni en PATH ni en ~/.opencode/bin."
    elif base_bin in ("claude", "aider", "gemini"):
        if not resolved_bin:
            return False, f"No se encontró '{base_bin}' en el sistema."
        inner_cmd = f"cd {shlex.quote(work_dir)} && {banner}{shlex.quote(resolved_bin)} {extra_args} {quoted_prompt}; exec bash"
    else:
        target_cmd = shlex.quote(resolved_bin) if resolved_bin else base_bin
        inner_cmd = f"cd {shlex.quote(work_dir)} && {banner}{target_cmd} {extra_args}; exec bash"

    terminals = [
        ["gnome-terminal", "--working-directory", work_dir, "--", "bash", "-ic", inner_cmd],
        ["x-terminal-emulator", "-e", "bash", "-ic", inner_cmd],
        ["konsole", "--workdir", work_dir, "-e", "bash", "-ic", inner_cmd],
        ["xfce4-terminal", "--working-directory", work_dir, "-e", f"bash -ic {shlex.quote(inner_cmd)}"],
        ["mate-terminal", "--working-directory", work_dir, "-e", f"bash -ic {shlex.quote(inner_cmd)}"],
    ]

    for cmd in terminals:
        if shutil.which(cmd[0]):
            try:
                subprocess.Popen(cmd, start_new_session=True)
                return True, f"Lanzado en {cmd[0]}"
            except Exception:
                continue

    return False, "No se encontró un emulador de terminal compatible."

HTML_TEMPLATE = r"""<!DOCTYPE html>
<html lang="es" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PG Project Hub</title>
<link rel="icon" type="image/png" href="/logo.png">
<style>
  :root, :root[data-theme="dark"] {
    --bg: #0b0e14;
    --surface: #151b26;
    --surface-2: #1e2636;
    --input-bg: #0f141e;
    --border: #2e394e;
    --border-hover: #4b5c7a;
    --text: #e2e8f0;
    --title: #f8fafc;
    --muted: #94a3b8;
    --accent: #3b82f6;
    --accent-hover: #2563eb;
    --bug: #ef4444;
    --dev: #f59e0b;
    --ok: #10b981;
    --badge-ver-bg: rgba(59, 130, 246, 0.16);
    --badge-ver-fg: #93c5fd;
    --badge-ver-bd: rgba(59, 130, 246, 0.35);
    --badge-git-bg: rgba(16, 185, 129, 0.14);
    --badge-git-fg: #6ee7b7;
    --badge-git-bd: rgba(16, 185, 129, 0.32);
    --modal-bg: rgba(4, 7, 13, 0.82);
    --shadow: 0 10px 28px rgba(0, 0, 0, 0.42);
  }

  :root[data-theme="light"] {
    --bg: #eef2f6;
    --surface: #ffffff;
    --surface-2: #e2e8f0;
    --input-bg: #f8fafc;
    --border: #cbd5e1;
    --border-hover: #94a3b8;
    --text: #1e293b;
    --title: #0f172a;
    --muted: #475569;
    --accent: #2563eb;
    --accent-hover: #1d4ed8;
    --bug: #dc2626;
    --dev: #d97706;
    --ok: #059669;
    --badge-ver-bg: #eff6ff;
    --badge-ver-fg: #1d4ed8;
    --badge-ver-bd: #bfdbfe;
    --badge-git-bg: #ecfdf5;
    --badge-git-fg: #047857;
    --badge-git-bd: #a7f3d0;
    --modal-bg: rgba(15, 23, 42, 0.58);
    --shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
  }

  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
    background: var(--bg);
    color: var(--text);
    line-height: 1.5;
    padding: 24px;
    transition: background 0.2s ease, color 0.2s ease;
  }

  .icon {
    width: 15px;
    height: 15px;
    stroke: currentColor;
    fill: none;
    stroke-width: 2;
    stroke-linecap: round;
    stroke-linejoin: round;
    flex-shrink: 0;
  }

  .container { max-width: 1520px; margin: 0 auto; }

  header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 22px;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--border);
  }

  .brand {
    display: flex;
    align-items: center;
    gap: 14px;
  }
  .brand-logo {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: #f8fafc;
    padding: 4px;
    border: 1px solid var(--border);
    flex-shrink: 0;
  }
  .brand h1 { font-size: 1.38rem; font-weight: 700; letter-spacing: -0.02em; color: var(--title); }
  .brand p { color: var(--muted); font-size: 0.82rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

  .header-right {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
  }

  .stats { display: flex; gap: 8px; flex-wrap: wrap; }

  .pill-btn {
    background: var(--surface-2);
    border: 1px solid var(--border);
    padding: 8px 14px;
    border-radius: 999px;
    font-size: 0.83rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--title);
  }
  .pill-btn:hover, .pill-btn.active {
    border-color: var(--accent);
    background: rgba(59, 130, 246, 0.18);
  }
  .dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
  .dot.bug { background: var(--bug); }
  .dot.dev { background: var(--dev); }
  .dot.ok { background: var(--ok); }

  .toolbar {
    display: flex;
    gap: 12px;
    margin-bottom: 22px;
    flex-wrap: wrap;
    align-items: center;
  }

  .search-wrap {
    flex: 1;
    min-width: 260px;
    position: relative;
    display: flex;
    align-items: center;
  }
  .search-wrap .icon {
    position: absolute;
    left: 13px;
    color: var(--muted);
    pointer-events: none;
  }
  .search-box {
    width: 100%;
    background: var(--surface);
    border: 1px solid var(--border);
    color: var(--text);
    padding: 10px 14px 10px 38px;
    border-radius: 9px;
    font-size: 0.9rem;
    outline: none;
  }
  .search-box:focus { border-color: var(--accent); }

  .filter-select {
    background: var(--surface);
    border: 1px solid var(--border);
    color: var(--title);
    padding: 10px 14px;
    border-radius: 9px;
    font-size: 0.86rem;
    font-weight: 600;
    cursor: pointer;
    outline: none;
    min-width: 185px;
  }
  .filter-select:focus { border-color: var(--accent); }

  .grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(410px, 1fr));
    gap: 18px;
  }

  .card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 18px;
    display: flex;
    flex-direction: column;
    gap: 13px;
    box-shadow: var(--shadow);
    transition: border-color 0.15s ease, background 0.2s ease;
  }
  .card:hover, .card:focus-within { border-color: var(--border-hover); }
  .card[data-status="bug"] { border-left: 4px solid var(--bug); }
  .card[data-status="desarrollo"] { border-left: 4px solid var(--dev); }
  .card[data-status="estable"] { border-left: 4px solid var(--ok); }

  .card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
  }

  .ext-slug {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.98rem;
    font-weight: 700;
    color: var(--title);
    word-break: break-all;
  }
  .ext-meta {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 5px;
    flex-wrap: wrap;
  }
  .badge {
    font-size: 0.71rem;
    padding: 2px 8px;
    border-radius: 6px;
    font-weight: 600;
    text-transform: uppercase;
    background: var(--surface-2);
    color: var(--muted);
    border: 1px solid var(--border);
    display: inline-flex;
    align-items: center;
    gap: 4px;
  }
  .badge.version {
    color: var(--badge-ver-fg);
    border-color: var(--badge-ver-bd);
    background: var(--badge-ver-bg);
  }
  .badge.git {
    text-transform: none;
    color: var(--badge-git-fg);
    border-color: var(--badge-git-bd);
    background: var(--badge-git-bg);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  }

  .header-controls {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
  }

  .icon-btn {
    background: var(--surface-2);
    border: 1px solid var(--border);
    color: var(--text);
    width: 30px;
    height: 30px;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.15s ease;
  }
  .icon-btn:hover { color: var(--title); border-color: var(--accent); }

  select.status-select {
    background: var(--surface-2);
    color: var(--title);
    border: 1px solid var(--border);
    border-radius: 7px;
    height: 30px;
    padding: 0 9px;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    outline: none;
  }

  .field-group { display: flex; flex-direction: column; gap: 6px; }
  .field-label-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
  }
  .field-label {
    font-size: 0.73rem;
    color: var(--muted);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
  }
  .paste-hint {
    font-size: 0.7rem;
    color: var(--muted);
  }

  /* Checklist estructurada de incidencias */
  .task-box {
    background: var(--input-bg);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 8px;
    display: flex;
    flex-direction: column;
    gap: 6px;
  }
  .task-list {
    display: flex;
    flex-direction: column;
    gap: 5px;
    max-height: 185px;
    overflow-y: auto;
  }
  .task-item {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 6px 8px;
    border-radius: 6px;
    background: var(--surface);
    border: 1px solid var(--border);
    font-size: 0.84rem;
    transition: border-color 0.15s ease;
  }
  .task-item:hover { border-color: var(--border-hover); }
  .task-item input[type="checkbox"] {
    margin-top: 3px;
    accent-color: var(--ok);
    cursor: pointer;
    width: 14px;
    height: 14px;
    flex-shrink: 0;
  }
  .task-text {
    flex: 1;
    color: var(--text);
    word-break: break-word;
    white-space: pre-wrap;
    line-height: 1.4;
    cursor: pointer;
  }
  .task-item.done .task-text {
    text-decoration: line-through;
    color: var(--muted);
    opacity: 0.75;
  }
  .task-item-actions {
    display: flex;
    align-items: center;
    gap: 3px;
    flex-shrink: 0;
  }
  .task-mini-btn {
    background: transparent;
    border: none;
    color: var(--muted);
    cursor: pointer;
    padding: 3px;
    display: inline-flex;
    border-radius: 4px;
  }
  .task-mini-btn:hover { color: var(--accent); background: var(--surface-2); }
  .task-mini-btn.del:hover { color: var(--bug); background: var(--surface-2); }

  .task-add-row {
    display: flex;
    gap: 6px;
  }
  .task-new-input {
    flex: 1;
    background: var(--surface);
    border: 1px solid var(--border);
    color: var(--text);
    border-radius: 6px;
    padding: 6px 9px;
    font-size: 0.83rem;
    outline: none;
  }
  .task-new-input:focus { border-color: var(--accent); }
  .task-add-btn {
    background: var(--surface-2);
    border: 1px solid var(--border);
    color: var(--title);
    border-radius: 6px;
    height: 30px;
    padding: 0 9px;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
  }
  .task-add-btn:hover { border-color: var(--accent); }

  /* Galería de capturas por tarjeta */
  .media-strip {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    padding-top: 2px;
  }
  .thumb-wrap {
    position: relative;
    width: 58px;
    height: 44px;
    border-radius: 6px;
    overflow: hidden;
    border: 1px solid var(--border);
    background: var(--surface);
    cursor: pointer;
    flex-shrink: 0;
  }
  .thumb-wrap:hover { border-color: var(--accent); }
  .thumb-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }
  .thumb-del {
    position: absolute;
    top: 2px;
    right: 2px;
    width: 16px;
    height: 16px;
    border-radius: 4px;
    border: none;
    background: rgba(15, 23, 42, 0.82);
    color: #ffffff;
    font-size: 11px;
    line-height: 1;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .thumb-del:hover { background: var(--bug); }

  .attach-btn {
    background: var(--surface-2);
    border: 1px dashed var(--border);
    color: var(--muted);
    border-radius: 6px;
    height: 32px;
    padding: 0 10px;
    font-size: 0.77rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s ease;
  }
  .attach-btn:hover { color: var(--title); border-color: var(--accent); }

  input.url-input:focus, input.modal-input:focus, select.modal-input:focus, textarea.modal-textarea:focus {
    border-color: var(--accent);
  }

  input.url-input, input.modal-input, select.modal-input {
    width: 100%;
    background: var(--input-bg);
    border: 1px solid var(--border);
    color: var(--text);
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 0.84rem;
    outline: none;
  }

  .card-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-top: auto;
    padding-top: 6px;
    flex-wrap: wrap;
  }

  .actions-left { display: flex; gap: 6px; flex-wrap: wrap; }

  .btn {
    border: none;
    border-radius: 8px;
    padding: 7px 12px;
    font-size: 0.81rem;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.15s ease;
  }
  .btn-primary {
    background: var(--accent);
    color: #ffffff;
  }
  .btn-primary:hover { background: var(--accent-hover); }

  .btn-secondary {
    background: var(--surface-2);
    color: var(--title);
    border: 1px solid var(--border);
  }
  .btn-secondary:hover { border-color: var(--accent); }

  .btn-save {
    background: var(--surface-2);
    color: var(--title);
    border: 1px solid var(--border);
  }
  .btn-save:hover { border-color: var(--border-hover); }
  .btn-save.dirty {
    background: var(--accent);
    color: #ffffff;
    border-color: var(--accent);
  }

  .btn-terminal {
    background: var(--ok);
    color: #ffffff;
    font-weight: 700;
  }
  .btn-terminal:hover { opacity: 0.92; }

  .modal-backdrop {
    position: fixed;
    inset: 0;
    background: var(--modal-bg);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 1000;
  }
  .modal-backdrop.open { display: flex; }

  .modal-box {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 14px;
    width: 100%;
    max-width: 680px;
    padding: 22px;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--border);
  }
  .modal-header h2 { font-size: 1.08rem; color: var(--title); display: flex; align-items: center; gap: 8px; }
  .modal-close {
    background: transparent;
    border: none;
    color: var(--muted);
    cursor: pointer;
    padding: 4px;
    display: inline-flex;
  }
  .modal-close:hover { color: var(--title); }

  .modal-hint { font-size: 0.84rem; color: var(--muted); }
  .input-row { display: flex; gap: 8px; }

  textarea.modal-textarea {
    width: 100%;
    min-height: 210px;
    background: var(--input-bg);
    border: 1px solid var(--border);
    color: var(--text);
    border-radius: 8px;
    padding: 13px;
    font-size: 0.89rem;
    font-family: inherit;
    line-height: 1.5;
    resize: vertical;
    outline: none;
  }
  textarea.modal-textarea.mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.86rem;
  }

  .modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
    padding-top: 6px;
  }

  .lightbox-img {
    max-width: 100%;
    max-height: 75vh;
    border-radius: 8px;
    border: 1px solid var(--border);
    object-fit: contain;
    background: #000000;
  }

  .toast {
    position: fixed;
    bottom: 22px;
    right: 22px;
    background: var(--title);
    color: var(--bg);
    font-weight: 600;
    padding: 10px 18px;
    border-radius: 9px;
    font-size: 0.86rem;
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.45);
    opacity: 0;
    transform: translateY(10px);
    transition: all 0.2s ease;
    pointer-events: none;
    z-index: 1100;
  }
  .toast.show { opacity: 1; transform: translateY(0); }
</style>
</head>
<body>
<div class="container">
  <header>
    <div class="brand">
      <img src="/logo.png" alt="PG Project Hub" class="brand-logo">
      <div>
        <h1>PG Project Hub</h1>
        <p id="base-path">Cargando directorio...</p>
      </div>
    </div>
    <div class="header-right">
      <div class="stats" id="stats-bar"></div>
      <button type="button" class="pill-btn" onclick="openGuideModal()" title="Guía de uso rápido">
        <svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        Guía rápida
      </button>
      <button type="button" class="pill-btn" onclick="openSettingsModal()" title="Configuración del panel">
        <svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
        Ajustes
      </button>
      <button type="button" class="pill-btn" id="theme-btn" onclick="toggleTheme()">Tema</button>
    </div>
  </header>

  <div class="toolbar">
    <div class="search-wrap">
      <svg class="icon" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="text" id="search" class="search-box" placeholder="Buscar por proyecto, rama, tecnología o tarea...">
    </div>
    <select id="stack-filter" class="filter-select" onchange="renderGrid()" title="Filtrar por tecnología">
      <option value="all">Todas las tecnologías</option>
    </select>
    <select id="sort-select" class="filter-select" onchange="renderGrid()" title="Ordenar proyectos">
      <option value="priority">Orden: Prioridad</option>
      <option value="alpha">Orden: Alfabético (A-Z)</option>
      <option value="recent">Orden: Más recientes</option>
    </select>
  </div>

  <div class="grid" id="grid"></div>
</div>

<!-- Modal Editor Amplio de Fallo / Mejora -->
<div class="modal-backdrop" id="task-modal" onclick="if(event.target === this) closeModal('task-modal')">
  <div class="modal-box" style="max-width:720px;">
    <div class="modal-header">
      <h2 id="task-modal-title">Redactar fallo o mejora</h2>
      <button type="button" class="modal-close" onclick="closeModal('task-modal')">
        <svg class="icon" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <p class="modal-hint">Escribe o edita con holgura toda la descripción u orden para este punto (puedes usar varios párrafos o listas):</p>
    <textarea id="task-modal-text" class="modal-textarea" placeholder="Describe detalladamente el fallo, comportamiento esperado o pasos de la mejora..."></textarea>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" onclick="closeModal('task-modal')">Cancelar</button>
      <button type="button" class="btn btn-primary" onclick="saveTaskFromModal()">Guardar punto</button>
    </div>
  </div>
</div>

<!-- Modal Prompt IA -->
<div class="modal-backdrop" id="prompt-modal" onclick="if(event.target === this) closeModal('prompt-modal')">
  <div class="modal-box" style="max-width:720px;">
    <div class="modal-header">
      <h2 id="modal-title">Preparar prompt para IA</h2>
      <button type="button" class="modal-close" onclick="closeModal('prompt-modal')">
        <svg class="icon" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <p class="modal-hint">Revisa o edita el contexto (incluye tus puntos pendientes y capturas adjuntas) antes de enviarlo:</p>
    <textarea id="modal-prompt-text" class="modal-textarea mono"></textarea>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" onclick="closeModal('prompt-modal')">Cancelar</button>
      <button type="button" class="btn btn-primary" onclick="copyModalPrompt()">
        <svg class="icon" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
        Copiar al portapapeles
      </button>
      <button type="button" class="btn btn-terminal" id="launch-ai-btn" onclick="sendToAssistantAI()">
        <svg class="icon" viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21 5 3"/></svg>
        Abrir en OpenCode
      </button>
    </div>
  </div>
</div>

<!-- Modal Visor de Captura -->
<div class="modal-backdrop" id="image-modal" onclick="if(event.target === this) closeModal('image-modal')">
  <div class="modal-box" style="max-width:920px; align-items:center;">
    <div class="modal-header" style="width:100%;">
      <h2 id="image-modal-title">Captura adjunta</h2>
      <button type="button" class="modal-close" onclick="closeModal('image-modal')">
        <svg class="icon" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <img id="image-modal-preview" src="" alt="Vista previa" class="lightbox-img">
    <div class="modal-footer" style="width:100%;">
      <button type="button" class="btn btn-primary" onclick="closeModal('image-modal')">Cerrar</button>
    </div>
  </div>
</div>

<!-- Modal Ajustes -->
<div class="modal-backdrop" id="settings-modal" onclick="if(event.target === this) closeModal('settings-modal')">
  <div class="modal-box">
    <div class="modal-header">
      <h2>Configuración de PG Project Hub</h2>
      <button type="button" class="modal-close" onclick="closeModal('settings-modal')">
        <svg class="icon" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>

    <div class="field-group">
      <label class="field-label">Carpeta raíz de proyectos</label>
      <div class="input-row">
        <input type="text" id="cfg-projects-dir" class="modal-input" placeholder="/home/usuario/Proyectos">
        <button type="button" class="btn btn-secondary" onclick="browseProjectsDir()">Examinar...</button>
      </div>
    </div>

    <div class="field-group">
      <label class="field-label">Editor de código preferido</label>
      <select id="cfg-editor" class="modal-input">
        <option value="auto">Detección automática (VS Code, VSCodium, Cursor...)</option>
        <option value="code">Visual Studio Code (code)</option>
        <option value="codium">VSCodium (codium)</option>
        <option value="cursor">Cursor (cursor)</option>
        <option value="zed">Zed (zed)</option>
        <option value="subl">Sublime Text (subl)</option>
      </select>
    </div>

    <div class="field-group">
      <label class="field-label">Asistente IA local al pulsar "Prompt IA"</label>
      <select id="cfg-ai-cli" class="modal-input">
        <option value="opencode-web">OpenCode · Interfaz Web en navegador (recomendado)</option>
        <option value="opencode">OpenCode · Terminal (opencode)</option>
        <option value="claude">Claude Code · Terminal (claude)</option>
        <option value="aider">Aider · Terminal (aider)</option>
        <option value="gemini">Gemini CLI · Terminal (gemini)</option>
      </select>
    </div>

    <div class="field-group">
      <label class="field-label">Carpeta de trabajo para OpenCode / CLI</label>
      <select id="cfg-cwd-mode" class="modal-input">
        <option value="root">Carpeta raíz de proyectos (contexto global)</option>
        <option value="project">Carpeta específica del proyecto seleccionado</option>
      </select>
    </div>

    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" onclick="closeModal('settings-modal')">Cancelar</button>
      <button type="button" class="btn btn-primary" onclick="saveSettings()">Guardar configuración</button>
    </div>
  </div>
</div>

<!-- Modal Guía Rápida -->
<div class="modal-backdrop" id="guide-modal" onclick="if(event.target === this) closeModal('guide-modal')">
  <div class="modal-box" style="max-width:680px;">
    <div class="modal-header">
      <h2>Guía rápida: cómo funciona PG Project Hub</h2>
      <button type="button" class="modal-close" onclick="closeModal('guide-modal')">
        <svg class="icon" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <div style="display:flex; flex-direction:column; gap:14px; font-size:0.9rem; line-height:1.55;">
      <p style="color:var(--muted);">Este programa sirve para tener todos tus proyectos ordenados en una sola pantalla, redactar fallos o mejoras con comodidad, pegar capturas de pantalla y abrir OpenCode o tu chat de IA en un clic.</p>
      <div style="background:var(--input-bg); border:1px solid var(--border); border-radius:10px; padding:12px 14px;">
        <strong style="color:var(--title); display:block; margin-bottom:4px;">1. Añade y edita fallos o mejoras con holgura</strong>
        Puedes escribir un punto rápido abajo y pulsar <strong>Enter</strong>, o pulsar el botón de <strong>ampliar</strong> (o hacer clic sobre cualquier punto ya escrito) para abrir una ventana grande donde redactar y corregir órdenes largas cómodamente.
      </div>
      <div style="background:var(--input-bg); border:1px solid var(--border); border-radius:10px; padding:12px 14px;">
        <strong style="color:var(--title); display:block; margin-bottom:4px;">2. Pega capturas de pantalla directamente (Ctrl + V)</strong>
        Haz una captura de pantalla de un error, pasa el ratón o haz clic dentro de la tarjeta del proyecto y pulsa <strong>Ctrl + V</strong> (o usa <strong>Adjuntar captura</strong>). Se guarda sola y su ruta se envía en el prompt a la IA.
      </div>
      <div style="background:var(--input-bg); border:1px solid var(--border); border-radius:10px; padding:12px 14px;">
        <strong style="color:var(--title); display:block; margin-bottom:4px;">3. Cambia el estado y abre VS Code o la carpeta</strong>
        Usa el desplegable superior para marcar <strong>Estable</strong>, <strong>En curso</strong> o <strong>Con fallos</strong>. Los iconos de al lado abren el proyecto en tu editor o en el explorador de archivos.
      </div>
      <div style="background:var(--input-bg); border:1px solid var(--border); border-radius:10px; padding:12px 14px;">
        <strong style="color:var(--title); display:block; margin-bottom:4px;">4. Conecta con OpenCode Web o Gemini en 1 clic</strong>
        Pulsa <strong>Abrir chat IA</strong> para ir a tu conversación en la nube y <strong>Prompt IA</strong> para abrir la interfaz web de <strong>OpenCode</strong> con el prompt ya copiado al portapapeles listo para pegar.
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-primary" onclick="closeModal('guide-modal')">Entendido</button>
    </div>
  </div>
</div>

<div class="toast" id="toast">Listo</div>

<script>
const ICONS = {
  sun: '<svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>',
  moon: '<svg class="icon" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>',
  folder: '<svg class="icon" viewBox="0 0 24 24"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
  code: '<svg class="icon" viewBox="0 0 24 24"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>',
  branch: '<svg class="icon" style="width:11px;height:11px;" viewBox="0 0 24 24"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>',
  image: '<svg class="icon" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
  plus: '<svg class="icon" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
  expand: '<svg class="icon" style="width:13px;height:13px;" viewBox="0 0 24 24"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>',
  edit: '<svg class="icon" style="width:13px;height:13px;" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
  x: '<svg class="icon" style="width:13px;height:13px;" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
  external: '<svg class="icon" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>',
  terminal: '<svg class="icon" viewBox="0 0 24 24"><polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>',
  save: '<svg class="icon" viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>'
};

let allProjects = [];
let currentFilter = 'all';
let appConfig = {};
let activeProjectPath = '';
let focusedSlug = '';
let editingTaskCtx = { slug: '', index: -1 };

function applyTheme(theme) {
  document.documentElement.setAttribute('data-theme', theme);
  localStorage.setItem('pg_hub_theme', theme);
  const btn = document.getElementById('theme-btn');
  if (btn) {
    btn.innerHTML = theme === 'dark' ? `${ICONS.sun} Claro` : `${ICONS.moon} Oscuro`;
  }
}

function toggleTheme() {
  const current = document.documentElement.getAttribute('data-theme') || 'dark';
  applyTheme(current === 'dark' ? 'light' : 'dark');
}

applyTheme(localStorage.getItem('pg_hub_theme') || 'dark');

async function loadData() {
  try {
    const res = await fetch('/api/projects');
    const data = await res.json();
    appConfig = data.config || {};
    document.getElementById('base-path').textContent = data.base_dir || '';
    allProjects = data.projects || [];
    populateStackFilter();
    renderStats();
    renderGrid();
  } catch (err) {
    document.getElementById('base-path').textContent = 'Error cargando proyectos';
  }
}

function populateStackFilter() {
  const select = document.getElementById('stack-filter');
  const currentVal = select.value;
  const stacks = [...new Set(allProjects.map(p => p.stack).filter(Boolean))].sort();
  select.innerHTML = '<option value="all">Todas las tecnologías</option>' +
    stacks.map(st => `<option value="${escapeHtml(st)}">${escapeHtml(st)}</option>`).join('');
  if (stacks.includes(currentVal)) {
    select.value = currentVal;
  }
}

function renderStats() {
  const counts = { all: allProjects.length, bug: 0, desarrollo: 0, estable: 0 };
  allProjects.forEach(p => { if (counts[p.status] !== undefined) counts[p.status]++; });

  const pills = [
    { key: 'all', label: `Todos (${counts.all})`, dot: '' },
    { key: 'bug', label: `Con fallos (${counts.bug})`, dot: '<span class="dot bug"></span>' },
    { key: 'desarrollo', label: `En curso (${counts.desarrollo})`, dot: '<span class="dot dev"></span>' },
    { key: 'estable', label: `Estables (${counts.estable})`, dot: '<span class="dot ok"></span>' }
  ];

  document.getElementById('stats-bar').innerHTML = pills.map(p => `
    <button type="button" class="pill-btn ${currentFilter === p.key ? 'active' : ''}" onclick="setFilter('${p.key}')">
      ${p.dot} ${p.label}
    </button>
  `).join('');
}

function setFilter(filter) {
  currentFilter = filter;
  renderStats();
  renderGrid();
}

function renderTasksHtml(proj) {
  const tasks = proj.tasks || [];
  if (!tasks.length) {
    return '<div style="font-size:0.8rem; color:var(--muted); padding:2px 4px;">Sin fallos ni tareas pendientes.</div>';
  }
  return tasks.map((t, idx) => `
    <div class="task-item ${t.done ? 'done' : ''}">
      <input type="checkbox" ${t.done ? 'checked' : ''} onchange="toggleTask('${escapeJs(proj.slug)}', ${idx})">
      <span class="task-text" onclick="openTaskEditorModal('${escapeJs(proj.slug)}', ${idx})" title="Haz clic para editar este punto en el editor amplio">${escapeHtml(t.text)}</span>
      <div class="task-item-actions">
        <button type="button" class="task-mini-btn" onclick="openTaskEditorModal('${escapeJs(proj.slug)}', ${idx})" title="Editar este punto">
          ${ICONS.edit}
        </button>
        <button type="button" class="task-mini-btn del" onclick="deleteTask('${escapeJs(proj.slug)}', ${idx})" title="Eliminar punto">
          ${ICONS.x}
        </button>
      </div>
    </div>
  `).join('');
}

function renderMediaHtml(proj) {
  const imgs = proj.images || [];
  const thumbs = imgs.map(img => {
    const srcUrl = `/api/media?slug=${encodeURIComponent(proj.slug)}&file=${encodeURIComponent(img.name)}`;
    return `
      <div class="thumb-wrap" onclick="openImageModal('${escapeJs(srcUrl)}', '${escapeJs(proj.slug + ' · ' + img.name)}')" title="Clic para ampliar captura">
        <img src="${srcUrl}" alt="${escapeHtml(img.name)}">
        <button type="button" class="thumb-del" onclick="event.stopPropagation(); deleteMedia('${escapeJs(proj.slug)}', '${escapeJs(img.name)}')" title="Eliminar captura">&times;</button>
      </div>
    `;
  }).join('');

  return `
    ${thumbs}
    <label class="attach-btn" title="Adjuntar imagen o captura desde archivo (también puedes pegar con Ctrl+V sobre la tarjeta)">
      ${ICONS.image} Adjuntar captura
      <input type="file" accept="image/*" style="display:none;" onchange="handleFileSelect(event, '${escapeJs(proj.slug)}')">
    </label>
  `;
}

function renderGrid() {
  const q = document.getElementById('search').value.toLowerCase().trim();
  const stackVal = document.getElementById('stack-filter').value;
  const sortVal = document.getElementById('sort-select').value;

  const filtered = allProjects.filter(proj => {
    const matchesStatus = currentFilter === 'all' || proj.status === currentFilter;
    const matchesStack = stackVal === 'all' || proj.stack === stackVal;
    const tasksText = (proj.tasks || []).map(t => t.text).join(' ').toLowerCase();
    const matchesQuery = !q ||
      proj.slug.toLowerCase().includes(q) ||
      proj.stack.toLowerCase().includes(q) ||
      (proj.branch && proj.branch.toLowerCase().includes(q)) ||
      tasksText.includes(q);
    return matchesStatus && matchesStack && matchesQuery;
  });

  const priority = { bug: 0, desarrollo: 1, estable: 2 };
  filtered.sort((a, b) => {
    if (sortVal === 'alpha') {
      return a.slug.localeCompare(b.slug);
    }
    if (sortVal === 'recent') {
      return (b.mtime || 0) - (a.mtime || 0);
    }
    const pa = priority[a.status] ?? 3;
    const pb = priority[b.status] ?? 3;
    return pa !== pb ? pa - pb : a.slug.localeCompare(b.slug);
  });

  const grid = document.getElementById('grid');
  if (!filtered.length) {
    grid.innerHTML = '<div style="grid-column:1/-1; background:var(--surface); border:1px dashed var(--border); border-radius:14px; padding:36px 24px; text-align:center; max-width:560px; margin:24px auto;"><h3 style="color:var(--title); margin-bottom:8px;">Bienvenido a PG Project Hub</h3><p style="color:var(--muted); font-size:0.9rem; margin-bottom:18px;">Aún no hay proyectos visibles aquí o no coincide ningún filtro. Selecciona la carpeta principal donde guardas tus trabajos para empezar.</p><div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;"><button type="button" class="btn btn-primary" onclick="openSettingsModal()">Elegir carpeta de proyectos</button><button type="button" class="btn btn-secondary" onclick="openGuideModal()">Ver guía rápida</button></div></div>';
    return;
  }

  grid.innerHTML = filtered.map(proj => `
    <div class="card" tabindex="0" onfocusin="focusedSlug='${escapeJs(proj.slug)}'" onmouseenter="focusedSlug='${escapeJs(proj.slug)}'" data-slug="${proj.slug}" data-version="${proj.version}" data-path="${escapeHtml(proj.path)}" data-status="${proj.status}">
      <div class="card-header">
        <div>
          <div class="ext-slug">${proj.slug}</div>
          <div class="ext-meta">
            <span class="badge version">v${proj.version}</span>
            <span class="badge">${proj.stack}</span>
            ${proj.branch ? `<span class="badge git" title="Rama Git activa">${ICONS.branch} ${escapeHtml(proj.branch)}</span>` : ''}
          </div>
        </div>
        <div class="header-controls">
          <button type="button" class="icon-btn" onclick="openEditor('${escapeJs(proj.path)}')" title="Abrir proyecto en editor de código">
            ${ICONS.code}
          </button>
          <button type="button" class="icon-btn" onclick="openFolder('${escapeJs(proj.path)}')" title="Abrir carpeta en el gestor de archivos">
            ${ICONS.folder}
          </button>
          <select class="status-select" onchange="changeCardStatus('${escapeJs(proj.slug)}', this)">
            <option value="estable" ${proj.status === 'estable' ? 'selected' : ''}>Estable</option>
            <option value="desarrollo" ${proj.status === 'desarrollo' ? 'selected' : ''}>En curso</option>
            <option value="bug" ${proj.status === 'bug' ? 'selected' : ''}>Con fallos</option>
          </select>
        </div>
      </div>

      <div class="field-group">
        <div class="field-label-row">
          <label class="field-label">Incidencias / Tareas pendientes</label>
          <span class="paste-hint">Clic en punto para editar · Ctrl+V captura</span>
        </div>
        <div class="task-box">
          <div class="task-list" id="tasks-${proj.slug}">
            ${renderTasksHtml(proj)}
          </div>
          <div class="task-add-row">
            <input type="text" class="task-new-input" placeholder="Añadir punto rápido y Enter..." onkeydown="if(event.key==='Enter'){event.preventDefault(); addTaskFromInput('${escapeJs(proj.slug)}', this);}">
            <button type="button" class="task-add-btn" onclick="addTaskFromBtn('${escapeJs(proj.slug)}', this)" title="Añadir punto rápido">${ICONS.plus}</button>
            <button type="button" class="task-add-btn" onclick="openTaskEditorModal('${escapeJs(proj.slug)}', -1)" title="Abrir editor amplio para redactar una orden o fallo largo">${ICONS.expand}</button>
          </div>
        </div>
        <div class="media-strip" id="media-${proj.slug}">
          ${renderMediaHtml(proj)}
        </div>
      </div>

      <div class="field-group">
        <label class="field-label">Enlace conversación IA (Gemini, Claude, ChatGPT...)</label>
        <input type="url" class="url-input" placeholder="https://gemini.google.com/app/..." value="${escapeHtml(proj.ai_url || '')}" oninput="markDirtyBySlug('${escapeJs(proj.slug)}')">
      </div>

      <div class="card-actions">
        <div class="actions-left">
          <button type="button" onclick="openAiChat(this)" class="btn btn-primary" title="Abrir conversación IA (o iniciar chat nuevo si está vacío)">
            ${ICONS.external} Abrir chat IA
          </button>
          <button type="button" class="btn btn-secondary" onclick="openPromptModal(this)">
            ${ICONS.terminal} Prompt IA
          </button>
        </div>
        <button type="button" class="btn btn-save" onclick="saveCard(this)">
          ${ICONS.save} Guardar
        </button>
      </div>
    </div>
  `).join('');
}

function getProj(slug) {
  return allProjects.find(p => p.slug === slug);
}

function getCardEl(slug) {
  return document.querySelector(`.card[data-slug="${CSS.escape(slug)}"]`);
}

function markDirtyBySlug(slug) {
  const card = getCardEl(slug);
  if (!card) return;
  const btn = card.querySelector('.btn-save');
  btn.classList.add('dirty');
  btn.innerHTML = `${ICONS.save} Guardar cambios`;
}

function changeCardStatus(slug, select) {
  const proj = getProj(slug);
  if (proj) proj.status = select.value;
  const card = getCardEl(slug);
  if (card) card.dataset.status = select.value;
  markDirtyBySlug(slug);
}

function addTaskFromInput(slug, input) {
  const val = input.value.trim();
  if (!val) return;
  const proj = getProj(slug);
  if (!proj) return;
  proj.tasks = proj.tasks || [];
  proj.tasks.push({ text: val, done: false });
  input.value = '';
  const listEl = document.getElementById(`tasks-${slug}`);
  if (listEl) listEl.innerHTML = renderTasksHtml(proj);
  markDirtyBySlug(slug);
}

function addTaskFromBtn(slug, btn) {
  const input = btn.parentElement.querySelector('.task-new-input');
  addTaskFromInput(slug, input);
}

function openTaskEditorModal(slug, idx) {
  const proj = getProj(slug);
  if (!proj) return;
  editingTaskCtx = { slug, index: idx };

  const titleEl = document.getElementById('task-modal-title');
  const textEl = document.getElementById('task-modal-text');

  if (idx >= 0 && proj.tasks && proj.tasks[idx]) {
    titleEl.textContent = `Editar punto · ${slug}`;
    textEl.value = proj.tasks[idx].text;
  } else {
    titleEl.textContent = `Nuevo fallo o mejora · ${slug}`;
    const card = getCardEl(slug);
    const inlineDraft = card ? card.querySelector('.task-new-input').value.trim() : '';
    textEl.value = inlineDraft;
    if (card) card.querySelector('.task-new-input').value = '';
  }

  document.getElementById('task-modal').classList.add('open');
  setTimeout(() => textEl.focus(), 40);
}

function saveTaskFromModal() {
  const { slug, index } = editingTaskCtx;
  const proj = getProj(slug);
  const text = document.getElementById('task-modal-text').value.trim();
  if (!proj) {
    closeModal('task-modal');
    return;
  }
  if (!text) {
    showToast('Escribe algún texto antes de guardar el punto');
    return;
  }
  proj.tasks = proj.tasks || [];
  if (index >= 0 && proj.tasks[index]) {
    proj.tasks[index].text = text;
  } else {
    proj.tasks.push({ text, done: false });
  }
  const listEl = document.getElementById(`tasks-${slug}`);
  if (listEl) listEl.innerHTML = renderTasksHtml(proj);
  markDirtyBySlug(slug);
  closeModal('task-modal');
}

function toggleTask(slug, idx) {
  const proj = getProj(slug);
  if (!proj || !proj.tasks || !proj.tasks[idx]) return;
  proj.tasks[idx].done = !proj.tasks[idx].done;
  const listEl = document.getElementById(`tasks-${slug}`);
  if (listEl) listEl.innerHTML = renderTasksHtml(proj);
  markDirtyBySlug(slug);
}

function deleteTask(slug, idx) {
  const proj = getProj(slug);
  if (!proj || !proj.tasks) return;
  proj.tasks.splice(idx, 1);
  const listEl = document.getElementById(`tasks-${slug}`);
  if (listEl) listEl.innerHTML = renderTasksHtml(proj);
  markDirtyBySlug(slug);
}

async function uploadImageBlob(slug, file) {
  if (!file || !slug) return;
  const reader = new FileReader();
  reader.onload = async () => {
    const res = await fetch('/api/upload-media', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        slug: slug,
        filename: file.name || 'captura.png',
        data_url: reader.result
      })
    });
    const data = await res.json();
    if (res.ok && data.ok) {
      const proj = getProj(slug);
      if (proj) {
        proj.images = proj.images || [];
        proj.images.push(data.image);
        const strip = document.getElementById(`media-${slug}`);
        if (strip) strip.innerHTML = renderMediaHtml(proj);
      }
      showToast(`Captura guardada en ${slug}`);
    } else {
      showToast(data.error || 'Error al guardar la imagen');
    }
  };
  reader.readAsDataURL(file);
}

function handleFileSelect(event, slug) {
  const file = event.target.files && event.target.files[0];
  if (file) uploadImageBlob(slug, file);
  event.target.value = '';
}

async function deleteMedia(slug, filename) {
  const res = await fetch('/api/delete-media', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ slug, filename })
  });
  if (res.ok) {
    const proj = getProj(slug);
    if (proj && proj.images) {
      proj.images = proj.images.filter(i => i.name !== filename);
      const strip = document.getElementById(`media-${slug}`);
      if (strip) strip.innerHTML = renderMediaHtml(proj);
    }
    showToast('Captura eliminada');
  }
}

function openImageModal(srcUrl, title) {
  document.getElementById('image-modal-title').textContent = title;
  document.getElementById('image-modal-preview').src = srcUrl;
  document.getElementById('image-modal').classList.add('open');
}

document.addEventListener('paste', e => {
  if (!focusedSlug) return;
  const items = (e.clipboardData || e.originalEvent?.clipboardData)?.items || [];
  for (const item of items) {
    if (item.type && item.type.startsWith('image/')) {
      const file = item.getAsFile();
      if (file) {
        e.preventDefault();
        uploadImageBlob(focusedSlug, file);
        break;
      }
    }
  }
});

function normalizeUrl(raw) {
  const val = (raw || '').trim();
  if (!val) return '';
  if (/^https?:\/\//i.test(val)) return val;
  return 'https://' + val;
}

async function openAiChat(btn) {
  const card = btn.closest('.card');
  const input = card.querySelector('.url-input');
  let url = normalizeUrl(input.value);
  if (!url) {
    url = 'https://gemini.google.com/app';
  } else {
    input.value = url;
  }
  try {
    const res = await fetch('/api/open-url', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ url })
    });
    if (res.ok) {
      showToast('Abriendo chat IA en el navegador...');
      return;
    }
  } catch (e) {}
  window.open(url, '_blank', 'noopener');
}

function openPromptModal(btn) {
  const card = btn.closest('.card');
  const slug = card.dataset.slug;
  const proj = getProj(slug);
  const version = card.dataset.version;
  const path = card.dataset.path;
  activeProjectPath = path;

  const pendingTasks = (proj?.tasks || []).filter(t => !t.done);
  const images = proj?.images || [];

  const lines = [
    `Trabajemos sobre el proyecto "${slug}" (versión: v${version}, ruta: ${path}).`
  ];
  if (pendingTasks.length) {
    lines.push('\nIncidencias / tareas pendientes:');
    pendingTasks.forEach((t, i) => lines.push(`${i + 1}. ${t.text}`));
  }
  if (images.length) {
    lines.push('\nCapturas de pantalla adjuntas del problema (puedes inspeccionarlas directamente):');
    images.forEach(img => lines.push(`- ${img.path}`));
  }
  lines.push('\nRevisa el estado actual del proyecto (y su hoja de ruta si existe) y dime cómo procedemos.');

  const cliMode = appConfig.ai_cli_command || 'opencode-web';
  const launchBtn = document.getElementById('launch-ai-btn');
  if (cliMode === 'opencode-web') {
    launchBtn.textContent = 'Abrir en OpenCode Web';
  } else {
    launchBtn.textContent = `Abrir en Terminal (${cliMode})`;
  }

  document.getElementById('modal-title').textContent = `Prompt IA · ${slug}`;
  document.getElementById('modal-prompt-text').value = lines.join('\n');
  document.getElementById('prompt-modal').classList.add('open');
}

function openGuideModal() {
  document.getElementById('guide-modal').classList.add('open');
}

function openSettingsModal() {
  document.getElementById('cfg-projects-dir').value = appConfig.projects_dir || '';
  document.getElementById('cfg-editor').value = appConfig.editor_command || 'auto';
  document.getElementById('cfg-ai-cli').value = appConfig.ai_cli_command || 'opencode-web';
  document.getElementById('cfg-cwd-mode').value = appConfig.ai_cli_cwd_mode || 'root';
  document.getElementById('settings-modal').classList.add('open');
}

function closeModal(id) {
  document.getElementById(id).classList.remove('open');
}

async function browseProjectsDir() {
  const current = document.getElementById('cfg-projects-dir').value;
  const res = await fetch('/api/browse', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ initial_dir: current })
  });
  const data = await res.json();
  if (data.path) {
    document.getElementById('cfg-projects-dir').value = data.path;
  } else if (data.error) {
    showToast(data.error);
  }
}

async function saveSettings() {
  const payload = {
    projects_dir: document.getElementById('cfg-projects-dir').value.trim(),
    editor_command: document.getElementById('cfg-editor').value,
    ai_cli_command: document.getElementById('cfg-ai-cli').value,
    ai_cli_cwd_mode: document.getElementById('cfg-cwd-mode').value
  };
  const res = await fetch('/api/settings', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  });
  if (res.ok) {
    closeModal('settings-modal');
    showToast('Configuración guardada');
    loadData();
  }
}

function copyModalPrompt() {
  const text = document.getElementById('modal-prompt-text').value;
  navigator.clipboard.writeText(text).then(() => {
    showToast('Prompt copiado al portapapeles');
    closeModal('prompt-modal');
  });
}

async function sendToAssistantAI() {
  const text = document.getElementById('modal-prompt-text').value;
  try { await navigator.clipboard.writeText(text); } catch (e) {}

  const res = await fetch('/api/terminal-ai', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ prompt: text, project_path: activeProjectPath })
  });
  const data = await res.json();
  if (res.ok && data.ok) {
    showToast(data.message || 'OpenCode abierto');
    closeModal('prompt-modal');
  } else {
    showToast(data.error || 'Prompt copiado al portapapeles');
  }
}

async function openFolder(path) {
  await fetch('/api/open-folder', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ path })
  });
}

async function openEditor(path) {
  const res = await fetch('/api/open-editor', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ path })
  });
  const data = await res.json();
  if (res.ok && data.ok) {
    showToast(data.message || 'Abriendo editor...');
  } else {
    showToast(data.error || 'No se encontró editor instalado');
  }
}

async function saveCard(btn) {
  const card = btn.closest('.card');
  const slug = card.dataset.slug;
  const proj = getProj(slug);

  const pendingInput = card.querySelector('.task-new-input');
  if (pendingInput && pendingInput.value.trim()) {
    addTaskFromInput(slug, pendingInput);
  }

  const aiUrl = normalizeUrl(card.querySelector('.url-input').value);
  card.querySelector('.url-input').value = aiUrl;

  const payload = {
    slug: slug,
    status: card.querySelector('.status-select').value,
    tasks: proj?.tasks || [],
    ai_url: aiUrl
  };

  const res = await fetch('/api/save', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  });

  if (res.ok) {
    btn.classList.remove('dirty');
    btn.innerHTML = `${ICONS.save} Guardar`;
    showToast(`Guardado: ${slug}`);
    if (proj) {
      proj.status = payload.status;
      proj.ai_url = payload.ai_url;
    }
    renderStats();
  }
}

function showToast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 2800);
}

function escapeHtml(str) {
  return String(str).replace(/[&<>"']/g, m => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[m]));
}
function escapeJs(str) {
  return String(str).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
}

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    closeModal('prompt-modal');
    closeModal('settings-modal');
    closeModal('guide-modal');
    closeModal('image-modal');
    closeModal('task-modal');
  }
});
document.getElementById('search').addEventListener('input', renderGrid);
loadData();
</script>
</body>
</html>
"""


class HubHandler(BaseHTTPRequestHandler):
    def log_message(self, format, *args):
        pass

    def _send_json(self, data: dict, status: int = 200):
        body = json.dumps(data, ensure_ascii=False).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _resolve_project_dir(self, slug_raw: str, cfg: dict) -> Path | None:
        base_dir = Path(cfg.get("projects_dir", "")).expanduser().resolve()
        slug = Path(slug_raw).name
        if not slug:
            return None
        target_dir = (base_dir / slug).resolve()
        if not str(target_dir).startswith(str(base_dir)) or not target_dir.is_dir():
            return None
        return target_dir

    def do_GET(self):
        parsed = urlparse(self.path)
        if parsed.path == "/":
            body = HTML_TEMPLATE.encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "text/html; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)
        elif parsed.path == "/logo.png":
            installed_logo = Path("/usr/share/icons/hicolor/256x256/apps/pg-project-hub.png")
            local_logo = Path(__file__).resolve().parent.parent / "assets" / "pg-project-hub.png"
            logo_path = installed_logo if installed_logo.exists() else local_logo
            if logo_path.exists():
                body = logo_path.read_bytes()
                self.send_response(200)
                self.send_header("Content-Type", "image/png")
                self.send_header("Content-Length", str(len(body)))
                self.end_headers()
                self.wfile.write(body)
            else:
                self.send_error(404)
        elif parsed.path == "/api/media":
            qs = parse_qs(parsed.query)
            slug = (qs.get("slug") or [""])[0]
            filename = Path((qs.get("file") or [""])[0]).name
            cfg = load_config()
            target_dir = self._resolve_project_dir(slug, cfg)
            if not target_dir or not filename:
                self.send_error(404)
                return
            img_path = (target_dir / MEDIA_DIRNAME / filename).resolve()
            if not str(img_path).startswith(str(target_dir)) or not img_path.is_file():
                self.send_error(404)
                return
            mime, _ = mimetypes.guess_type(str(img_path))
            body = img_path.read_bytes()
            self.send_response(200)
            self.send_header("Content-Type", mime or "image/png")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)
        elif parsed.path == "/api/projects":
            cfg = load_config()
            base_dir = cfg.get("projects_dir", "")
            self._send_json({
                "base_dir": base_dir,
                "config": cfg,
                "projects": scan_projects(base_dir),
            })
        else:
            self.send_error(404)

    def do_POST(self):
        parsed = urlparse(self.path)
        length = int(self.headers.get("Content-Length", 0))
        raw = self.rfile.read(length).decode("utf-8")
        data = json.loads(raw) if raw else {}
        cfg = load_config()

        if parsed.path == "/api/save":
            target_dir = self._resolve_project_dir(data.get("slug", ""), cfg)
            if not target_dir:
                self._send_json({"error": "Directorio inválido"}, 400)
                return

            tasks = data.get("tasks", [])
            plain_notes = "\n".join(f"- {t.get('text', '')}" for t in tasks if not t.get("done"))

            state_file = target_dir / STATE_FILENAME
            state_payload = {
                "status": data.get("status", "estable"),
                "ai_url": data.get("ai_url", ""),
                "tasks": tasks,
                "notes": plain_notes,
            }
            state_file.write_text(json.dumps(state_payload, indent=2, ensure_ascii=False), encoding="utf-8")
            self._send_json({"ok": True})

        elif parsed.path == "/api/upload-media":
            target_dir = self._resolve_project_dir(data.get("slug", ""), cfg)
            data_url = data.get("data_url", "")
            if not target_dir or "," not in data_url:
                self._send_json({"error": "Datos de imagen inválidos"}, 400)
                return

            header, b64_data = data_url.split(",", 1)
            ext = ".png"
            if "image/jpeg" in header or "image/jpg" in header:
                ext = ".jpg"
            elif "image/webp" in header:
                ext = ".webp"
            elif "image/gif" in header:
                ext = ".gif"

            media_dir = target_dir / MEDIA_DIRNAME
            media_dir.mkdir(parents=True, exist_ok=True)
            filename = f"captura_{int(time.time() * 1000)}{ext}"
            img_path = media_dir / filename
            img_path.write_bytes(base64.b64decode(b64_data))

            self._send_json({
                "ok": True,
                "image": {"name": filename, "path": str(img_path)}
            })

        elif parsed.path == "/api/delete-media":
            target_dir = self._resolve_project_dir(data.get("slug", ""), cfg)
            filename = Path(data.get("filename", "")).name
            if not target_dir or not filename:
                self._send_json({"error": "Parámetros inválidos"}, 400)
                return
            img_path = (target_dir / MEDIA_DIRNAME / filename).resolve()
            if str(img_path).startswith(str(target_dir)) and img_path.is_file():
                img_path.unlink()
            self._send_json({"ok": True})

        elif parsed.path == "/api/settings":
            save_config({
                "projects_dir": data.get("projects_dir", cfg["projects_dir"]),
                "editor_command": data.get("editor_command", "auto"),
                "ai_cli_command": data.get("ai_cli_command", "opencode-web"),
                "ai_cli_cwd_mode": data.get("ai_cli_cwd_mode", "root"),
            })
            self._send_json({"ok": True})

        elif parsed.path == "/api/browse":
            picked = pick_directory_dialog(data.get("initial_dir", str(Path.home())))
            if picked:
                self._send_json({"path": picked})
            else:
                self._send_json({"error": "No se seleccionó carpeta o falta zenity/kdialog"})

        elif parsed.path == "/api/open-url":
            url = data.get("url", "").strip()
            if url.startswith(("http://", "https://")):
                open_url_in_browser(url)
                self._send_json({"ok": True})
            else:
                self._send_json({"error": "URL no válida"}, 400)

        elif parsed.path == "/api/open-folder":
            folder = Path(data.get("path", "")).expanduser()
            if folder.is_dir() and shutil.which("xdg-open"):
                subprocess.Popen(["xdg-open", str(folder)], start_new_session=True)
            self._send_json({"ok": True})

        elif parsed.path == "/api/open-editor":
            ok, msg = open_in_editor(data.get("path", ""), cfg)
            if ok:
                self._send_json({"ok": True, "message": msg})
            else:
                self._send_json({"ok": False, "error": msg}, 400)

        elif parsed.path == "/api/terminal-ai":
            ok, msg = launch_ai_assistant(
                data.get("prompt", "").strip(),
                data.get("project_path", ""),
                cfg,
            )
            if ok:
                self._send_json({"ok": True, "message": msg})
            else:
                self._send_json({"ok": False, "error": msg}, 500)
        else:
            self.send_error(404)


def is_server_running(port: int) -> bool:
    try:
        with urllib.request.urlopen(f"http://127.0.0.1:{port}/api/projects", timeout=0.5) as resp:
            return resp.status == 200
    except Exception:
        return False


def open_app_window(url: str):
    app_browsers = ["google-chrome", "chromium", "chromium-browser", "brave-browser", "microsoft-edge"]
    for browser in app_browsers:
        if shutil.which(browser):
            subprocess.Popen(
                [browser, f"--app={url}", f"--class={APP_SLUG}"],
                start_new_session=True,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            return
    webbrowser.open(url)


def main():
    cfg = load_config()
    port = int(cfg.get("port", DEFAULT_PORT))
    url = f"http://127.0.0.1:{port}"

    if "--daemon" not in sys.argv:
        if not is_server_running(port):
            subprocess.Popen(
                [sys.executable, str(Path(__file__).resolve()), "--daemon"],
                start_new_session=True,
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
            )
            for _ in range(20):
                if is_server_running(port):
                    break
                time.sleep(0.1)
        open_app_window(url)
        return

    server = HTTPServer(("127.0.0.1", port), HubHandler)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass


if __name__ == "__main__":
    main()

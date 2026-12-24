#!/usr/bin/env python3
import hashlib, json, tarfile, os, re, shutil, subprocess, sys, urllib.parse, zipfile
import xml.etree.ElementTree as ET
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any, Dict, List, Optional

BASE_DIR = Path(__file__).resolve().parent
def _get_state_dir() -> Path:
    snap_user_data = os.environ.get("SNAP_USER_DATA")
    if snap_user_data:
        return Path(snap_user_data) / "pg-studio"
    xdg_data = os.environ.get("XDG_DATA_HOME")
    if xdg_data:
        return Path(xdg_data) / "pg-studio"
    return Path.home() / ".local" / "share" / "pg-studio"

STATE_DIR = _get_state_dir()
UI_DIR = BASE_DIR / "ui"
INBOX_DIR = STATE_DIR / "inbox"
WORKSPACE_DIR = STATE_DIR / "workspace"
CATALOG_DIR = STATE_DIR / "catalog"
DIST_DIR = STATE_DIR / "dist"
CONFIG_FILE = CATALOG_DIR / "_config.json"
for d in (INBOX_DIR, WORKSPACE_DIR, CATALOG_DIR, DIST_DIR):
    d.mkdir(parents=True, exist_ok=True)

if not CONFIG_FILE.exists():
    for candidate in (
        Path.home() / ".local" / "share" / "pg-studio" / "catalog" / "_config.json",
        BASE_DIR / "catalog" / "_config.json",
    ):
        if candidate.exists():
            CONFIG_FILE.write_text(candidate.read_text(encoding="utf-8"), encoding="utf-8")
            break
JUNK_NAMES = {".ds_store", "thumbs.db", "desktop.ini", "__macosx"}
JUNK_EXTS = {".bak", ".tmp", ".swp", ".orig", ".log"}
JUNK_DIRS = {".git", ".svn", ".idea", ".vscode", "__macosx", "node_modules"}
LINK_KEYS = ["website_url","docs_url","demo_url","download_url","support_url","changelog_url"]
ALLOWED_VIS = {"hidden", "text", "video_modal"}
HOST, PORT = "127.0.0.1", 8765
def load_config():
    try: return json.loads(CONFIG_FILE.read_text(encoding="utf-8"))
    except Exception: return {"extra_scan_dirs": []}
def save_config(cfg): CONFIG_FILE.write_text(json.dumps(cfg, indent=2), encoding="utf-8")

def get_inbox_dir():
    cfg = load_config()
    custom = (cfg.get("inbox_dir") or "").strip()
    if custom:
        p = Path(custom).expanduser()
        p.mkdir(parents=True, exist_ok=True)
        return p
    INBOX_DIR.mkdir(parents=True, exist_ok=True)
    return INBOX_DIR

def is_safe_path(base, target):
    try: br, tr = base.resolve(), target.resolve(); return str(tr).startswith(str(br)+os.sep) or tr==br
    except Exception: return False
def safe_extract_zip(zip_path, dest_dir):
    if dest_dir.exists(): shutil.rmtree(dest_dir)
    dest_dir.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(zip_path, "r") as zf:
        for info in zf.infolist():
            name = info.filename.replace("\\", "/")
            if name.startswith("/") or ".." in Path(name).parts: raise ValueError(f"Zip Slip: {name}")
            if (info.external_attr >> 16) & 0o170000 == 0o120000: raise ValueError(f"Symlink: {name}")
            target = dest_dir / name
            if not is_safe_path(dest_dir, target): raise ValueError(f"Fuera de workspace: {name}")
            if info.is_dir(): target.mkdir(parents=True, exist_ok=True)
            else:
                target.parent.mkdir(parents=True, exist_ok=True)
                with zf.open(info, "r") as s, open(target, "wb") as d: shutil.copyfileobj(s, d)
def is_junk_path(rel_path):
    for p in Path(rel_path).parts:
        if p.lower() in JUNK_DIRS or p.lower() in JUNK_NAMES: return True
    return Path(rel_path).suffix.lower() in JUNK_EXTS
def is_safe_url(url):
    if not url: return True
    u = url.strip()
    if u.startswith("/") and not u.startswith("//"): return True
    p = urllib.parse.urlparse(u)
    return p.scheme.lower() == "https" and bool(p.netloc)
def sha256_file(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for ch in iter(lambda: f.read(65536), b""): h.update(ch)
    return h.hexdigest()
def find_manifest_xml(root_dir):
    for pat in ("*.xml", "*/*.xml"):
        for p in sorted(root_dir.glob(pat)):
            try:
                if ET.parse(p).getroot().tag == "extension": return p
            except Exception: continue
    return None
def find_manifest_xml(root_dir):
    for pat in ("*.xml", "*/*.xml"):
        for p in sorted(root_dir.glob(pat)):
            try:
                if ET.parse(p).getroot().tag == "extension": return p
            except Exception: continue
    return None
def parse_manifest_info(xp):
    info = {"name": xp.stem, "element": xp.stem, "type": "unknown", "group": "", "version": "0.0.0", "author": "", "author_url": "", "namespace": "", "namespace_path": "", "description": "", "links": {}}
    try:
        r = ET.parse(xp).getroot()
        info["type"], info["group"] = r.attrib.get("type", "unknown"), r.attrib.get("group", "")
        for t, k in [("name","name"),("version","version"),("author","author"),("authorUrl","author_url"),("description","description")]:
            el = r.find(t)
            if el is not None and el.text: info[k] = el.text.strip()
        ns = r.find("namespace")
        if ns is not None: info["namespace"], info["namespace_path"] = (ns.text or "").strip(), ns.attrib.get("path", "").strip()
        if info["author_url"]: info["links"]["website_url"] = info["author_url"]
        for k in LINK_KEYS:
            el = r.find(k)
            if el is not None and el.text and el.text.strip(): info["links"][k] = el.text.strip()
    except Exception as e: info["parse_error"] = str(e)
    return info
def scan_links_in_files(ext_dir):
    found, pat = {}, re.compile(r"(website_url|docs_url|demo_url|download_url|support_url|changelog_url)\s*['\"]?\s*[:=]\s*['\"]([^'\"]+)['\"]", re.I)
    for f in ext_dir.rglob("*"):
        if not f.is_file() or f.suffix.lower() not in {".php",".ini",".json",".xml"} or is_junk_path(str(f.relative_to(ext_dir))): continue
        try:
            for m in pat.finditer(f.read_text(encoding="utf-8", errors="ignore")):
                if m.group(1).lower() not in found and m.group(2).strip(): found[m.group(1).lower()] = m.group(2).strip()
        except Exception: continue
    return found
def catalog_path(ext_id):
    return CATALOG_DIR / f"{re.sub(r'[^a-zA-Z0-9._-]', '_', ext_id)}.json"
def enforce_strict_visibility(entry):
    cleaned = []
    for i in entry.get("contextual_help", []):
        desc, vid, mode = (i.get("description") or "").strip(), (i.get("video_url") or "").strip(), i.get("visibility", "hidden")
        if mode not in ALLOWED_VIS: mode = "hidden"
        if not desc and not vid: mode = "hidden"
        elif mode == "video_modal" and not vid: mode = "text" if desc else "hidden"
        cleaned.append({"section_key": (i.get("section_key") or "").strip(), "title": (i.get("title") or "").strip(), "description": desc, "video_url": vid, "visibility": mode})
    entry["contextual_help"] = cleaned
    return entry
def load_catalog_entry(ext_id, defaults):
    cp = catalog_path(ext_id)
    if cp.exists():
        try: return enforce_strict_visibility(json.loads(cp.read_text(encoding="utf-8")))
        except Exception: pass
    return enforce_strict_visibility({"ext_id": ext_id, "profile": "distribution", "internal_notes": "", "links": defaults.get("links", {}), "contextual_help": [], "last_build": None, "updated_at": datetime.now(timezone.utc).isoformat()})
def save_catalog_entry(ext_id, entry):
    entry = enforce_strict_visibility(entry)
    entry["ext_id"], entry["updated_at"] = ext_id, datetime.now(timezone.utc).isoformat()
    catalog_path(ext_id).write_text(json.dumps(entry, indent=2, ensure_ascii=False), encoding="utf-8")
    return entry

def detect_extension_sections(ws_key):
    import zipfile
    edit = WORKSPACE_DIR / ws_key / "src"
    if not edit.exists():
        return [{"key": "general", "label": "[General] General"}]

    # 1. Cargar traducciones desde los .ini (prioridad es-ES, respaldo en-GB / resto)
    lang_map = {}

    def load_ini(text, is_es=False):
        for line in text.splitlines():
            s = line.strip()
            if not s or s.startswith(";") or "=" not in s:
                continue
            k, v = s.split("=", 1)
            k = k.strip().upper()
            v = v.strip().strip('"').strip("'").replace('\\"', '"').strip()
            if not k or not v:
                continue
            if is_es or k not in lang_map:
                lang_map[k] = v

    def is_spanish_path(path_str):
        lp = path_str.lower().replace("\\", "/")
        return "/es-es/" in lp or lp.startswith("es-es.") or ".es-es." in lp

    # Leer .ini sueltos en src/
    for fpath in edit.rglob("*.ini"):
        try:
            load_ini(fpath.read_text(encoding="utf-8", errors="ignore"), is_spanish_path(str(fpath)))
        except Exception:
            pass

    # Leer .ini dentro de los ZIPs anidados (pkg_* -> packages/*.zip)
    for zpath in edit.rglob("*.zip"):
        try:
            with zipfile.ZipFile(zpath, "r") as zf:
                for info in zf.infolist():
                    if info.filename.lower().endswith(".ini"):
                        try:
                            load_ini(zf.read(info).decode("utf-8", errors="ignore"), is_spanish_path(info.filename))
                        except Exception:
                            pass
        except Exception:
            pass

    def resolve_label(raw_lbl, fallback_key):
        if not raw_lbl:
            return fallback_key.replace("_", " ").replace("-", " ").capitalize()
        lbl = raw_lbl.strip()
        upper = lbl.upper()
        if upper in lang_map:
            return lang_map[upper]
        # Si es una constante de Joomla sin traducción en los .ini, limpiar y usar el nombre legible
        if re.fullmatch(r"[A-Z0-9_]+", lbl) and "_" in lbl:
            return fallback_key.replace("_", " ").replace("-", " ").capitalize()
        return lbl

    found = []
    seen = set()

    def add_sec(key, label=None, group="General"):
        k = re.sub(r"[^a-zA-Z0-9_.:-]+", "_", str(key).strip().lower()).strip("_")
        if not k or len(k) < 2 or k in ("id", "name", "type", "class", "value", "default", "submit", "cancel", "csrf", "task", "option", "view"):
            return
        if k not in seen and len(found) < 80:
            seen.add(k)
            lbl = (label or k.replace("_", " ").capitalize()).strip()
            found.append({"key": k, "label": f"[{group}] {lbl}"})

    def scan_text(txt, filename=""):
        lf = filename.lower()
        if "/site/" in lf or "tmpl/default" in lf or "mod_" in lf:
            scope_view = "Front"
        elif "/admin/" in lf or "administrator/" in lf:
            scope_view = "Back"
        else:
            scope_view = "Panel"

        # 1. data-section con <span>, data-section, data-pane, data-tab
        for m in re.finditer(r'data-section=["\']([a-zA-Z0-9_-]+)["\'][^>]*>(?:(?!<\/button>).){0,300}?<span[^>]*>([^<]{2,60})</span>', txt, re.S | re.I):
            add_sec(f"sec:{m.group(1)}", resolve_label(m.group(2).strip(), m.group(1)), scope_view)
        for m in re.finditer(r'data-(?:section|pane|tab)=["\']([a-zA-Z0-9_-]+)["\']', txt):
            add_sec(f"sec:{m.group(1)}", m.group(1).replace("_", " ").capitalize(), scope_view)

        # 2. Pestañas Joomla uitab.addTab / bootstrap.addTab
        for m in re.finditer(r"(?:uitab|bootstrap)\.addTab\s*\([^,]+,\s*['\"]([a-zA-Z0-9_-]+)['\"]\s*,\s*([^,\)]+)", txt):
            k = m.group(1)
            lbl = m.group(2).strip().strip("'\"")
            if "Text::_" in lbl or "::" in lbl:
                const_m = re.search(r"['\"]([A-Z0-9_]+)['\"]", lbl)
                lbl = resolve_label(const_m.group(1) if const_m else "", k)
            add_sec(f"tab:{k}", lbl, scope_view)

        # 3. <fieldset name="..."> y <field name="..."> en XML (Configuración y Opciones)
        if lf.endswith(".xml"):
            for m in re.finditer(r'<fieldset[^>]+name=["\']([^"\']+)["\'](?:[^>]*label=["\']([^"\']+)["\'])?', txt):
                name, lbl = m.group(1), m.group(2)
                add_sec(f"cfg:{name}", resolve_label(lbl, name), "Configuración")

            # Desactivado para no saturar con cientos de campos sueltos
            # for m in re.finditer(r'<field[^>]+name=["\']([a-zA-Z0-9_-]+)["\'](?:[^>]*label=["\']([^"\']+)["\'])?', txt):
            #                 fname, flbl = m.group(1), m.group(2)
            #                 if fname.startswith(("spacer", "note", "pginfo")):
            #                     continue
            #                 add_sec(f"opt:{fname}", resolve_label(flbl, fname), "Opción")

    def scan_path_for_views(path_str):
        lp = path_str.replace("\\", "/")
        vm = re.search(r'(?:(admin|administrator|site)/)?(?:src/View|views|tmpl)/([a-zA-Z0-9_-]+)(?:/([a-zA-Z0-9_-]+)\.php)?', lp)
        if not vm:
            return
        area, vname, tmpl = vm.group(1) or "", vm.group(2), vm.group(3)
        if vname.lower() in ("css", "js", "images", "fonts", "layouts", "media"):
            return
        scope = "Front" if area == "site" else ("Back" if area in ("admin", "administrator") else "Vista")
        add_sec(f"view:{vname}", vname.replace("_", " ").capitalize(), scope)
        if tmpl and tmpl.lower() not in ("index",):
            add_sec(f"tmpl:{vname}_{tmpl}", f"{vname} → {tmpl}", scope)

    # 2. Escanear archivos sueltos en workspace/<ws_key>/src
    for fpath in list(edit.rglob("*.php")) + list(edit.rglob("*.html")) + list(edit.rglob("*.js")) + list(edit.rglob("*.xml")):
        try:
            rel = str(fpath.relative_to(edit))
            scan_path_for_views(rel)
            scan_text(fpath.read_text(encoding="utf-8", errors="ignore"), rel)
        except Exception:
            pass

    # 3. Escanear dentro de ZIPs anidados (paquetes pkg_* -> packages/*.zip)
    for zpath in edit.rglob("*.zip"):
        try:
            with zipfile.ZipFile(zpath, "r") as zf:
                for info in zf.infolist():
                    lname = info.filename.lower()
                    scan_path_for_views(info.filename)
                    if any(lname.endswith(ext) for ext in (".php", ".html", ".js", ".xml")):
                        try:
                            scan_text(zf.read(info).decode("utf-8", errors="ignore"), info.filename)
                        except Exception:
                            pass
        except Exception:
            pass

    # 4. Respaldo solo si no se detectó absolutamente nada
    if not found:
        for g in [("general", "General"), ("configuracion", "Configuración"), ("licencia", "Licencia"), ("soporte", "Soporte")]:
            add_sec(g[0], g[1], "General")

    return sorted(found, key=lambda x: x["label"])


PACKAGE_SUFFIXES = (
    ".zip", ".tar.gz", ".tgz", ".tar.xz", ".tar.bz2", ".tar",
    ".deb", ".rpm", ".appimage", ".flatpak", ".snap",
    ".sh", ".exe", ".msi", ".dmg", ".pkg",
)

def _match_package_suffix(path_name: str):
    low = path_name.lower()
    for suf in PACKAGE_SUFFIXES:
        if low.endswith(suf):
            return suf
    return None

def _strip_package_suffix(path_name: str, suf: str):
    return path_name[:-len(suf)] if suf else path_name

def safe_extract_tar(tar_path, dest_dir):
    dest_dir = Path(dest_dir)
    dest_dir.mkdir(parents=True, exist_ok=True)
    with tarfile.open(tar_path, "r:*") as tf:
        for member in tf.getmembers():
            member_path = (dest_dir / member.name).resolve()
            if not str(member_path).startswith(str(dest_dir.resolve())):
                continue
            tf.extract(member, dest_dir)

def scan_all_extensions():
    cfg = load_config()
    scan_dirs = [INBOX_DIR] + [Path(p) for p in cfg.get("extra_scan_dirs", []) if Path(p).exists()]
    discovered, seen = [], set()
    skip_parts = ("pg-packager", "historico", "releases", "backup", "backups", "dist", "workspace", "packages")
    for sdir in scan_dirs:
        for fpath in sorted(sdir.rglob("*")):
            if not fpath.is_file():
                continue
            suf = _match_package_suffix(fpath.name)
            if not suf:
                continue
            if sdir != INBOX_DIR and (any(x.lower() in skip_parts for x in fpath.parts) or "kickstart" in fpath.name.lower()):
                continue
            key_path = str(fpath.resolve())
            if key_path in seen:
                continue
            seen.add(key_path)
            stem = _strip_package_suffix(fpath.name, suf)
            m = re.match(r"^([a-zA-Z0-9_.-]+?)[-_]v?(\d+\.\d+(?:\.\d+)?.*)$", stem)
            ext_id, version = (m.group(1), m.group(2)) if m else (stem, "0.0.0")
            ws_dir = WORKSPACE_DIR / f"{ext_id}__{version}"
            orig, edit = ws_dir / "_original", ws_dir / "src"
            is_zip = suf == ".zip"
            is_tar = suf in (".tar.gz", ".tgz", ".tar.xz", ".tar.bz2", ".tar")
            if (is_zip or is_tar) and not edit.exists():
                try:
                    if is_zip:
                        safe_extract_zip(fpath, orig)
                    else:
                        safe_extract_tar(fpath, orig)
                    shutil.copytree(orig, edit, dirs_exist_ok=True)
                except Exception as e:
                    discovered.append({"ws_key": ws_dir.name, "ext_id": ext_id, "version": version, "zip_name": fpath.name, "error": str(e)})
                    continue
            xp = find_manifest_xml(edit) if edit.exists() else None
            default_type = "package" if is_tar else ("installer" if not is_zip else "unknown")
            meta = parse_manifest_info(xp) if xp else {"links": {}, "version": version, "name": ext_id, "type": default_type}
            links = scan_links_in_files(edit) if edit.exists() else {}
            cat = load_catalog_entry(ext_id, {"links": {**links, **meta.get("links", {})}})
            discovered.append({
                "ws_key": ws_dir.name,
                "ext_id": ext_id,
                "name": meta.get("name", ext_id),
                "version": meta.get("version", version),
                "type": meta.get("type", default_type),
                "group": meta.get("group", ""),
                "namespace": meta.get("namespace", ""),
                "zip_name": fpath.name,
                "profile": cat.get("profile", "distribution"),
                "last_build": cat.get("last_build"),
                "size_kb": round(fpath.stat().st_size / 1024, 1),
            })
    return discovered

def validate_extension(ws_key, draft_catalog=None):
    edit = WORKSPACE_DIR / ws_key / "src"
    if not edit.exists() or not is_safe_path(WORKSPACE_DIR, edit):
        return {"ok": False, "errors": ["Workspace no encontrado"], "warnings": [], "checks": {}}
    errors, warnings, checks = [], [], {}
    xp = find_manifest_xml(edit)
    if not xp:
        errors.append("Falta manifiesto XML (<extension>)."); checks["xml"] = "fail"
    else:
        meta = parse_manifest_info(xp); checks["xml"] = "fail" if meta.get("parse_error") else "pass"
        if meta.get("parse_error"): errors.append(f"Error XML: {meta['parse_error']}")
        ns, nsp = meta.get("namespace", ""), meta.get("namespace_path", "")
        checks["psr4"] = ("pass" if (edit / nsp).exists() else "fail") if (ns and nsp) else ("warn" if ns else "skip")
    junk = [str(f.relative_to(edit)) for f in edit.rglob("*") if is_junk_path(str(f.relative_to(edit)))]
    checks["junk"] = "warn" if junk else "pass"
    if junk: warnings.append(f"{len(junk)} archivo(s) residuales.")
    jerr = 0
    for f in edit.rglob("*.json"):
        if not is_junk_path(str(f.relative_to(edit))):
            try: json.loads(f.read_text(encoding="utf-8"))
            except Exception as e: errors.append(f"JSON inválido en {f.name}: {e}"); jerr += 1
    checks["json"] = "fail" if jerr else "pass"
    jerr = 0
    for f in edit.rglob("*.json"):
        if not is_junk_path(str(f.relative_to(edit))):
            try: json.loads(f.read_text(encoding="utf-8"))
            except Exception as e: errors.append(f"JSON inválido en {f.name}: {e}"); jerr += 1
    checks["json"] = "fail" if jerr else "pass"
    if draft_catalog:
        bad = [f"{k}: {v}" for k, v in (draft_catalog.get("links") or {}).items() if v and not is_safe_url(v)]
        bad += [f"video_url: {i.get('video_url')}" for i in (draft_catalog.get("contextual_help") or []) if i.get("video_url") and not is_safe_url(i.get("video_url"))]
        checks["urls"] = "fail" if bad else "pass"
        if bad: errors.append("URLs inseguras: " + ", ".join(bad))
    php = shutil.which("php")
    if php:
        pfs = [f for f in edit.rglob("*.php") if not is_junk_path(str(f.relative_to(edit)))]
        fails = [f"{pf.relative_to(edit)}" for pf in pfs if subprocess.run([php, "-l", str(pf)], capture_output=True).returncode != 0]
        checks["php_lint"] = "fail" if fails else f"pass ({len(pfs)})"
        if fails: errors.append("Error PHP en: " + ", ".join(fails[:5]))
    else:
        warnings.append("php no encontrado; se omitió php -l."); checks["php_lint"] = "skip"
    return {"ok": len(errors) == 0, "errors": errors, "warnings": warnings, "checks": checks, "junk_count": len(junk)}
def package_extension(ws_key, catalog_data):
    val = validate_extension(ws_key, catalog_data)
    if not val["ok"]: raise ValueError(" | ".join(val["errors"]))
    edit = WORKSPACE_DIR / ws_key / "src"
    ext_id, profile = catalog_data.get("ext_id") or ws_key.split("__")[0], catalog_data.get("profile", "distribution")
    saved = save_catalog_entry(ext_id, catalog_data)
    xp, version = find_manifest_xml(edit), "0.0.0"
    if xp:
        tree = ET.parse(xp); root = tree.getroot(); ve = root.find("version")
        if ve is not None and ve.text: version = ve.text.strip()
        web = (saved.get("links") or {}).get("website_url", "").strip()
        if web:
            au = root.find("authorUrl")
            if au is None: au = ET.SubElement(root, "authorUrl")
            au.text = web
        tree.write(xp, encoding="utf-8", xml_declaration=True)
    if profile == "distribution":
        import re as _re_ver
        _ver_file = CATALOG_DIR / "_versions.json"
        _ver_db = {}
        if _ver_file.exists():
            try:
                _ver_db = json.loads(_ver_file.read_text(encoding="utf-8"))
            except Exception:
                _ver_db = {}

        def _parse_ver(v: str):
            _mm = _re_ver.match(r"^(\d+)\.(\d+)\.(\d+)(.*)$", str(v).strip())
            if not _mm:
                return None
            return (int(_mm.group(1)), int(_mm.group(2)), int(_mm.group(3)), _mm.group(4))

        _base_v = _parse_ver(version)
        _last_v = _parse_ver(_ver_db.get(ext_id, "")) if _ver_db.get(ext_id) else None
        _pick = _base_v
        if _last_v and (not _base_v or _last_v[:3] >= _base_v[:3]):
            _pick = _last_v

        if _pick:
            version = f"{_pick[0]}.{_pick[1]}.{_pick[2] + 1}{_pick[3]}"
            _ver_db[ext_id] = version
            _ver_file.write_text(json.dumps(_ver_db, indent=2, ensure_ascii=False), encoding="utf-8")
            for _xp in sorted(edit.glob("*.xml")):
                try:
                    _xt = _xp.read_text(encoding="utf-8", errors="ignore")
                    if "<extension" in _xt and "<version>" in _xt:
                        _xt_new = _re_ver.sub(r"(<version>)([^<]+)(</version>)", rf"\g<1>{version}\g<3>", _xt, count=1)
                        if _xt_new != _xt:
                            _xp.write_text(_xt_new, encoding="utf-8")
                except Exception:
                    pass
            print(f"[PG Packager] Versión incrementada automáticamente a: {version}", flush=True)
    pub_help = [{"section_key": i["section_key"], "title": i["title"], "description": i["description"], "video_url": i["video_url"] if i["visibility"]=="video_modal" else "", "visibility": i["visibility"]} for i in saved.get("contextual_help", []) if not (profile=="distribution" and i.get("visibility")=="hidden")]
    meta_out = {"extension": ext_id, "version": version, "links": {k: v for k, v in (saved.get("links") or {}).items() if v}, "contextual_help": pub_help}
    if profile == "internal_review": meta_out["internal_notes"] = saved.get("internal_notes", "")
    (edit / "pg_studio_meta.json").write_text(json.dumps(meta_out, indent=2, ensure_ascii=False), encoding="utf-8")
    suf = "" if profile == "distribution" else "-internal"
    zname = f"{ext_id}-{version}{suf}.zip"
    zpath = DIST_DIR / zname
    with zipfile.ZipFile(zpath, "w", compression=zipfile.ZIP_DEFLATED) as zf:
        for f in sorted(edit.rglob("*")):
            if not f.is_file() or is_junk_path(str(f.relative_to(edit))): continue
            if profile == "distribution" and f.name.lower() in {"internal_notes.md","internal_notes.txt","todo.md"}: continue
            rel_arc = str(f.relative_to(edit)).replace("\\", "/")
            if f.suffix.lower() == ".zip" and "packages/" in rel_arc.lower():
                import io as _io
                meta_bytes = (edit / "pg_studio_meta.json").read_bytes()
                buf = _io.BytesIO()
                with zipfile.ZipFile(f, "r") as zin, zipfile.ZipFile(buf, "w", compression=zipfile.ZIP_DEFLATED) as zout:
                    for item in zin.infolist():
                        if item.filename == "pg_studio_meta.json":
                            continue
                        data = zin.read(item.filename)
                        if item.filename.lower().endswith(".xml") and "/" not in item.filename:
                            try:
                                xtxt = data.decode("utf-8", errors="ignore")
                                if "<extension" in xtxt and "pg_studio_meta.json" not in xtxt:
                                    # Si es un componente, insertar en <administration><files>; si no, en el primer <files>
                                    admin_idx = xtxt.find("<administration>")
                                    if admin_idx != -1:
                                        end_files = xtxt.find("</files>", admin_idx)
                                        if end_files != -1:
                                            xtxt = xtxt[:end_files] + "        <filename>pg_studio_meta.json</filename>\n        " + xtxt[end_files:]
                                    else:
                                        end_files = xtxt.find("</files>")
                                        if end_files != -1:
                                            xtxt = xtxt[:end_files] + "        <filename>pg_studio_meta.json</filename>\n    " + xtxt[end_files:]
                                    data = xtxt.encode("utf-8")
                            except Exception:
                                pass
                        zout.writestr(item, data)
                    zout.writestr("pg_studio_meta.json", meta_bytes)
                    if "admin/" in [x.filename for x in zin.infolist()] or any(x.filename.startswith("admin/") for x in zin.infolist()):
                        zout.writestr("admin/pg_studio_meta.json", meta_bytes)
                zf.writestr(rel_arc, buf.getvalue())
            else:
                zf.write(f, arcname=rel_arc)
    # Si es distribución, copiar también el ZIP generado a su carpeta en /media/paco/ARCHIVO/PacoGuio/software/
    if profile == "distribution":
        try:
            import shutil as _shutil
            sw_root = BASE_DIR.parent  # /media/paco/ARCHIVO/PacoGuio/software
            target_dir = None
            ws_meta_file = WORKSPACE_DIR / ws_key / "meta.json"
            if ws_meta_file.exists():
                wm = json.loads(ws_meta_file.read_text(encoding="utf-8"))
                src_p = wm.get("source_zip") or wm.get("source_path") or ""
                if src_p:
                    sp = Path(src_p)
                    if sp.parent.exists() and sp.parent != BASE_DIR:
                        target_dir = sp.parent
            if target_dir is None:
                import re as _re
                def _norm_name(s: str) -> str:
                    s = s.lower()
                    s = _re.sub(r"^(pkg_|com_|mod_|plg_system_|plg_content_|plg_user_|plg_search_|plg_finder_|plg_ajax_|plg_editors-xtd_|plugin[-_])", "", s)
                    s = _re.sub(r"(_pro|-pro)$", "", s)
                    return _re.sub(r"[^a-z0-9]+", "", s)

                want_free = "free" in ext_id.lower()
                want = _norm_name(ext_id)
                best = None
                for cand in sorted(sw_root.iterdir()):
                    if not cand.is_dir() or cand.name in ("pg-packager", "Historico", "Histórico"):
                        continue
                    c_free = "free" in cand.name.lower()
                    if want_free != c_free:
                        continue
                    cn = _norm_name(cand.name)
                    if cn == want:
                        best = cand
                        break
                    if want and cn and (want in cn or cn in want):
                        best = cand
                target_dir = best
            if target_dir and target_dir.exists():
                _shutil.copy2(zpath, target_dir / zname)
                print(f"[PG Packager] Copiado a distribución: {target_dir / zname}", flush=True)
        except Exception as _e:
            print(f"[PG Packager] Aviso al copiar a software/: {_e}", flush=True)
    digest = sha256_file(zpath)
    (DIST_DIR / f"{zname}.sha256").write_text(f"{digest}  {zname}\n", encoding="utf-8")
    bm = {"ext_id": ext_id, "version": version, "profile": profile, "zip_name": zname, "sha256": digest, "size_bytes": zpath.stat().st_size, "built_at": datetime.now(timezone.utc).isoformat()}
    (DIST_DIR / f"{ext_id}-{version}{suf}.build.json").write_text(json.dumps(bm, indent=2, ensure_ascii=False), encoding="utf-8")
    saved["last_build"] = bm; save_catalog_entry(ext_id, saved)
    return bm
def diff_workspace(ws_key):
    o, e = WORKSPACE_DIR / ws_key / "_original", WORKSPACE_DIR / ws_key / "src"
    if not o.exists() or not e.exists(): return {"added": [], "removed": [], "modified": []}
    of = {str(f.relative_to(o)): sha256_file(f) for f in o.rglob("*") if f.is_file()}
    ef = {str(f.relative_to(e)): sha256_file(f) for f in e.rglob("*") if f.is_file()}
    return {"added": sorted(k for k in ef if k not in of), "removed": sorted(k for k in of if k not in ef), "modified": sorted(k for k in ef if k in of and ef[k] != of[k])}


# --- PG STUDIO EDITOR HELPERS ---
def _editor_build_tree(root_dir, current_dir):
    items = []
    ignore = {".git", "__pycache__", "node_modules"}
    try:
        entries = sorted(current_dir.iterdir(), key=lambda p: (not p.is_dir(), p.name.lower()))
    except Exception:
        return items
    for p in entries:
        if p.name in ignore:
            continue
        rel = p.relative_to(root_dir).as_posix()
        if p.is_dir():
            items.append({"type": "dir", "name": p.name, "path": rel, "children": _editor_build_tree(root_dir, p)})
        else:
            items.append({"type": "file", "name": p.name, "path": rel})
    return items

def _editor_lint_file(target_path):
    import subprocess, json as _json, xml.etree.ElementTree as _ET
    suf = target_path.suffix.lower()
    if suf == ".php":
        try:
            r = subprocess.run(["php", "-l", str(target_path)], capture_output=True, text=True, timeout=10)
            out = (r.stdout + "\n" + r.stderr).strip()
            return {"ok": r.returncode == 0, "output": out}
        except FileNotFoundError:
            return {"ok": False, "output": "El binario 'php' no está instalado en este sistema."}
    elif suf == ".xml":
        try:
            _ET.parse(str(target_path))
            return {"ok": True, "output": "XML válido."}
        except Exception as e:
            return {"ok": False, "output": f"Error XML: {e}"}
    elif suf == ".json":
        try:
            _json.loads(target_path.read_text(encoding="utf-8"))
            return {"ok": True, "output": "JSON válido."}
        except Exception as e:
            return {"ok": False, "output": f"Error JSON: {e}"}
    return {"ok": True, "output": f"Sin validador automático para archivos '{suf}' (puedes guardar con normalidad)."}
# --- FIN PG STUDIO EDITOR HELPERS ---


# --- PG STUDIO AUDIT & JED CHECKER + CACHE ---
import time as _pg_time
_PG_EXT_CACHE = {"ts": 0.0, "data": None}

def _get_extensions_cached(force=False):
    now = _pg_time.time()
    if force or _PG_EXT_CACHE["data"] is None or (now - _PG_EXT_CACHE["ts"]) > 30.0:
        _PG_EXT_CACHE["data"] = scan_all_extensions()
        _PG_EXT_CACHE["ts"] = now
    return _PG_EXT_CACHE["data"]

def _editor_run_audit(ws_key, mode="deep", single_file=""):
    import subprocess, json as _json, xml.etree.ElementTree as _ET, re as _re
    edit = WORKSPACE_DIR / ws_key / "src"
    if not edit.exists() or not is_safe_path(WORKSPACE_DIR, edit):
        return {"ok": False, "error": "Extensión no encontrada"}

    ext_id = ws_key.split("__", 1)[0]
    files = []
    if single_file:
        t = (edit / single_file).resolve()
        if not is_safe_path(edit, t) or not t.is_file():
            return {"ok": False, "error": "Archivo no válido"}
        files = [t]
    else:
        ignore = {".git", "__pycache__", "node_modules", "vendor"}
        for p in sorted(edit.rglob("*")):
            if p.is_file() and not any(part in ignore for part in p.parts):
                if p.suffix.lower() in (".php", ".xml", ".json", ".js"):
                    files.append(p)

    issues = []

    def add_issue(file_rel, line, severity, rule, msg):
        prompt = (
            f"En la extensión Joomla `{ext_id}`, archivo `{file_rel}`"
            + (f" (línea {line})" if line else "")
            + f", se detectó [{severity.upper()} - {rule}]: {msg}. "
            "Corrígelo manteniendo compatibilidad con Joomla 5/6 y devuélveme el fragmento/archivo listo para pegar en PG Studio Packager."
        )
        issues.append({
            "file": file_rel,
            "line": line,
            "severity": severity,
            "rule": rule,
            "message": msg,
            "prompt": prompt
        })

    # Reglas de auditoría profunda (Joomla 5/6 + sintaxis)
    joomla_deprecated = [
        (_re.compile(r"\bJFactory::"), "J3/J4 Obsoleto", "Uso de JFactory:: (usa Factory:: de Joomla\\CMS\\Factory)"),
        (_re.compile(r"\bJRequest::"), "J3 Obsoleto", "Uso de JRequest:: (usa Factory::getApplication()->getInput())"),
        (_re.compile(r"\bJError::"), "J3 Obsoleto", "Uso de JError:: (usa excepciones PHP / enqueueMessage)"),
        (_re.compile(r"\bJURI::"), "J3/J4 Obsoleto", "Uso de JURI:: (usa Uri:: de Joomla\\CMS\\Uri\\Uri)"),
        (_re.compile(r"\bJText::"), "J3/J4 Obsoleto", "Uso de JText:: (usa Text:: de Joomla\\CMS\\Language\\Text)"),
        (_re.compile(r"\bJRoute::"), "J3/J4 Obsoleto", "Uso de JRoute:: (usa Route:: de Joomla\\CMS\\Router\\Route)"),
        (_re.compile(r"\b(var_dump|print_r|dd)\s*\("), "Debug olvidado", "Llamada de depuración encontrada en el código"),
    ]

    # Reglas de seguridad / JED Checker
    jed_security = [
        (_re.compile(r"\beval\s*\("), "Seguridad JED", "Uso de eval() no permitido o muy penalizado en JED"),
        (_re.compile(r"\bbase64_decode\s*\("), "Seguridad JED", "Uso de base64_decode() suele generar rechazo/revisión manual en JED"),
        (_re.compile(r"\bshell_exec\s*\(|\bexec\s*\(|\bsystem\s*\("), "Seguridad JED", "Ejecución de comandos del sistema detectada"),
    ]

    for p in files:
        rel = p.relative_to(edit).as_posix()
        suf = p.suffix.lower()
        try:
            text = p.read_text(encoding="utf-8", errors="ignore")
        except Exception:
            continue
        lines = text.splitlines()

        if suf == ".php":
            # 1. Sintaxis PHP (si php está instalado)
            if mode == "deep":
                try:
                    r = subprocess.run(["php", "-l", str(p)], capture_output=True, text=True, timeout=6)
                    if r.returncode != 0:
                        err = (r.stdout + " " + r.stderr).strip()
                        add_issue(rel, 0, "error", "PHP Syntax", err)
                except FileNotFoundError:
                    pass

            # 2. JED: defined('_JEXEC')
            if mode == "jed":
                if "_JEXEC" not in text and "namespace " in text or ("_JEXEC" not in text and len(lines) > 3):
                    add_issue(rel, 1, "error", "JED _JEXEC", "Falta comprobación de acceso directo: defined('_JEXEC') or die;")
                if "license" not in text.lower() and "gpl" not in text.lower():
                    add_issue(rel, 1, "warning", "JED Licencia", "No se menciona licencia GPL en la cabecera del archivo PHP.")
                for i, ln in enumerate(lines, 1):
                    for pat, rule, msg in jed_security:
                        if pat.search(ln):
                            add_issue(rel, i, "error", rule, msg)
            else:
                for i, ln in enumerate(lines, 1):
                    for pat, rule, msg in joomla_deprecated:
                        if pat.search(ln):
                            add_issue(rel, i, "warning", rule, msg)

        elif suf == ".xml":
            try:
                tree = _ET.parse(str(p))
                root = tree.getroot()
                if mode == "jed" and root.tag == "extension":
                    for tag in ("name", "author", "license", "version", "description"):
                        el = root.find(tag)
                        if el is None or not (el.text or "").strip():
                            add_issue(rel, 1, "warning", "JED Manifest", f"Falta o está vacía la etiqueta <{tag}> en el XML principal.")
                    if root.find("updateservers") is None:
                        add_issue(rel, 1, "info", "JED Updates", "No se encontró <updateservers> en el manifest XML (recomendado para JED).")
            except Exception as e:
                add_issue(rel, 0, "error", "XML inválido", str(e))

        elif suf == ".json" and mode == "deep":
            try:
                _json.loads(text)
            except Exception as e:
                add_issue(rel, 0, "error", "JSON inválido", str(e))

    return {
        "ok": True,
        "ext_id": ext_id,
        "mode": mode,
        "scope": single_file or "toda la extensión",
        "files_scanned": len(files),
        "issues": issues
    }
# --- FIN PG STUDIO AUDIT & JED CHECKER ---



def _get_drive_root():
    cfg = load_config() if "load_config" in globals() else {}
    raw = (cfg.get("drive_sync_dir") or "").strip()
    if raw:
        return Path(raw).expanduser()
    return Path(f"/run/user/{os.getuid()}/gvfs/google-drive:host=pacoguio.com,user=contactar/0ACX81yseeuL-Uk9PVA/1V74pvzxibraIr2lr6qGaYuUvaBfjISsn")

def _export_audit_to_drive(ws_key, mode="deep", issues=None):
    import os as _os, time as _t, shutil as _shutil
    drive_root = _get_drive_root()
    if not drive_root.exists():
        return {"ok": False, "error": "Carpeta de Google Drive (GVFS) no montada."}

    edit = WORKSPACE_DIR / ws_key / "src"
    if not edit.exists() or not is_safe_path(WORKSPACE_DIR, edit):
        return {"ok": False, "error": "Extensión no encontrada."}

    ext_id = ws_key.split("__", 1)[0]
    zip_copied = None

    # 1. Buscar el último ZIP empaquetado de esta extensión y copiarlo a la raíz de Drive SIN número de versión
    dist_dir = BASE_DIR / "dist"
    if dist_dir.exists():
        candidates = sorted(
            [p for p in dist_dir.glob(f"{ext_id}*.zip") if p.is_file()],
            key=lambda p: p.stat().st_mtime,
            reverse=True
        )
        if candidates:
            latest_zip = candidates[0]
            target_zip = drive_root / f"{ext_id}.zip"
            _shutil.copy2(latest_zip, target_zip)
            zip_copied = target_zip.name

    # 2. Exportar el informe de auditoría en PG-Studio-Audits/
    if issues is None:
        audit = _editor_run_audit(ws_key, mode=mode, single_file="")
        if not audit.get("ok"):
            return audit
        issues = audit.get("issues", [])

    stamp = _t.strftime("%Y%m%d_%H%M%S")
    label = "JED Checker" if mode == "jed" else "Auditoría profunda"
    out_dir = drive_root / "PG-Studio-Audits"
    out_dir.mkdir(parents=True, exist_ok=True)
    fname = f"{ext_id}_{mode}_{stamp}.md"
    out_file = out_dir / fname

    lines = [
        f"# {label} — `{ext_id}`",
        "",
        "## Prompt para Gemini con Workspace",
        f"Revisa los siguientes hallazgos detectados por PG Studio Packager en la extensión Joomla `{ext_id}` ({label}).",
        "Para cada fallo, devuélveme el bloque de código corregido manteniendo compatibilidad total con Joomla 5/6 y listo para pegar en PG Studio Packager.",
        "",
        f"**Total de hallazgos:** {len(issues)}",
        "",
        "---",
        ""
    ]

    if not issues:
        lines.append("Sin problemas detectados en este análisis.")
    else:
        for idx, it in enumerate(issues, 1):
            rel = it.get("file", "")
            ln = int(it.get("line") or 0)
            lines.append(f"### {idx}. [{it.get('rule', 'Regla')}] `{rel}`" + (f":{ln}" if ln else ""))
            lines.append(f"- **Severidad:** {it.get('severity', 'warning').upper()}")
            lines.append(f"- **Detalle:** {it.get('message', '')}")
            if rel and ln > 0:
                fp = (edit / rel).resolve()
                if is_safe_path(edit, fp) and fp.is_file():
                    try:
                        content = fp.read_text(encoding="utf-8", errors="ignore").splitlines()
                        s = max(0, ln - 6)
                        e = min(len(content), ln + 5)
                        snippet = "\n".join(f"{i+1}: {content[i]}" for i in range(s, e))
                        lines.extend(["", "```php", snippet, "```"])
                    except Exception:
                        pass
            lines.append("")

    out_file.write_text("\n".join(lines), encoding="utf-8")
    return {
        "ok": True,
        "filename": zip_copied or fname,
        "zip_copied": zip_copied,
        "audit_file": f"PG-Studio-Audits/{fname}",
        "issues_count": len(issues)
    }


def _sync_zip_to_drive(ws_key):
    import os as _os, shutil as _shutil
    try:
        drive_root = _get_drive_root()
        if not drive_root.exists():
            return {"ok": False, "error": "Drive (GVFS) no montado"}
        ext_id = ws_key.split("__", 1)[0]
        dist_dir = BASE_DIR / "dist"
        if not dist_dir.exists():
            return {"ok": False, "error": "No existe dist/"}
        candidates = sorted(
            [p for p in dist_dir.glob(f"{ext_id}*.zip") if p.is_file()],
            key=lambda p: p.stat().st_mtime,
            reverse=True
        )
        if not candidates:
            return {"ok": False, "error": f"No se encontró ZIP para {ext_id}"}
        target_zip = drive_root / f"{ext_id}.zip"
        _shutil.copy2(candidates[0], target_zip)
        return {"ok": True, "filename": target_zip.name}
    except Exception as e:
        return {"ok": False, "error": str(e)}


def _panel_get_dir():
    cfg = load_config() if "load_config" in globals() else {}
    raw = cfg.get("panel_extensions_dir") or "/home/paco/Proyectos/Joomla-Extensions"
    return Path(raw).expanduser()

def _panel_parse_manifest(ext_dir: Path):
    import xml.etree.ElementTree as ET
    info = {"title": ext_dir.name, "version": "0.0.0", "type": "extension"}
    xml_candidates = list(ext_dir.glob("*.xml")) + list(ext_dir.glob("*/*.xml"))
    for xml_path in sorted(xml_candidates, key=lambda p: (len(p.parts), p.stem != ext_dir.name)):
        try:
            tree = ET.parse(xml_path)
            root = tree.getroot()
            if root.tag in ("extension", "package"):
                info["type"] = root.attrib.get("type", root.tag)
                v = root.find("version")
                if v is not None and v.text:
                    info["version"] = v.text.strip()
                n = root.find("name")
                if n is not None and n.text:
                    info["title"] = n.text.strip()
                break
        except Exception:
            continue
    if info["version"] == "0.0.0":
        import json as _j, re as _r
        for vfile in ("VERSION", "version.txt", "version"):
            vp = ext_dir / vfile
            if vp.is_file():
                vt = vp.read_text(encoding="utf-8", errors="ignore").strip().splitlines()
                if vt and vt[0].strip():
                    info["version"] = vt[0].strip().lstrip("v")
                    info["type"] = "app"
                    break
        if info["version"] == "0.0.0" and (ext_dir / "package.json").is_file():
            try:
                pj = _j.loads((ext_dir / "package.json").read_text(encoding="utf-8"))
                if pj.get("version"):
                    info["version"] = str(pj["version"])
                    info["type"] = "app"
                if pj.get("name") and info["title"] == ext_dir.name:
                    info["title"] = str(pj["name"])
            except Exception:
                pass
        if info["version"] == "0.0.0":
            for tf in ("pyproject.toml", "setup.py", "DEBIAN/control", "app.py"):
                tp = ext_dir / tf
                if tp.is_file():
                    txt = tp.read_text(encoding="utf-8", errors="ignore")
                    m = _r.search(r"""(?im)^\s*(?:version|__version__)\s*[:=]\s*["']?([0-9]+\.[0-9]+(?:\.[0-9]+)?)""", txt)
                    if m:
                        info["version"] = m.group(1)
                        info["type"] = "app"
                        break
    return info

def _panel_list_extensions():
    import json as _json
    base_dir = _panel_get_dir()
    if not base_dir.exists():
        return {"ok": True, "base_dir": str(base_dir), "extensions": []}
    ignore = {".git", ".vscode", ".idea", "dist", "build", "capturas", "__pycache__", "node_modules", "pg-packager-studio"}
    exts = []
    for d in sorted(base_dir.iterdir()):
        if not d.is_dir() or d.name in ignore or d.name.startswith("."):
            continue
        meta = _panel_parse_manifest(d)
        state_file = d / ".pg_panel.json"
        state = {"status": "estable", "notes": "", "gemini_url": ""}
        if state_file.is_file():
            try:
                loaded = _json.loads(state_file.read_text(encoding="utf-8"))
                if isinstance(loaded, dict):
                    state.update(loaded)
            except Exception:
                pass
        exts.append({
            "slug": d.name,
            "path": str(d),
            "title": meta["title"],
            "version": meta["version"],
            "type": meta["type"],
            "status": state.get("status", "estable"),
            "notes": state.get("notes", ""),
            "gemini_url": state.get("gemini_url", ""),
        })
    return {"ok": True, "base_dir": str(base_dir), "extensions": exts}

def _panel_save_extension(payload):
    import json as _json
    slug = (payload.get("slug") or "").strip()
    base_dir = _panel_get_dir()
    ext_dir = (base_dir / slug).resolve()
    if not slug or not str(ext_dir).startswith(str(base_dir.resolve())) or not ext_dir.is_dir():
        return {"ok": False, "error": "Extensión no encontrada"}
    state_file = ext_dir / ".pg_panel.json"
    data = {
        "status": payload.get("status", "estable"),
        "notes": payload.get("notes", ""),
        "gemini_url": (payload.get("gemini_url") or "").strip(),
    }
    state_file.write_text(_json.dumps(data, ensure_ascii=False, indent=2), encoding="utf-8")
    return {"ok": True}

def _panel_launch_opencode(prompt_text):
    import subprocess as _sp, shutil as _sh, shlex as _sx
    term = _sh.which("gnome-terminal") or _sh.which("x-terminal-emulator") or _sh.which("konsole")
    if not term:
        return {"ok": False, "error": "No se encontró terminal gráfica (prompt copiado al portapapeles)."}
    cmd_inner = f"opencode --prompt {_sx.quote(prompt_text)}; exec bash"
    try:
        if "gnome-terminal" in term:
            _sp.Popen([term, "--", "bash", "-lc", cmd_inner])
        else:
            _sp.Popen([term, "-e", f"bash -lc {_sx.quote(cmd_inner)}"])
        return {"ok": True}
    except Exception as e:
        return {"ok": False, "error": str(e)}

class Handler(BaseHTTPRequestHandler):
    def _send_json(self, data, status=200):
        raw = json.dumps(data, ensure_ascii=False).encode("utf-8")
        self.send_response(status); self.send_header("Content-Type", "application/json; charset=utf-8"); self.send_header("Content-Length", str(len(raw))); self.end_headers(); self.wfile.write(raw)
    def _read_json(self):
        n = int(self.headers.get("Content-Length", "0"))
        return json.loads(self.rfile.read(n).decode("utf-8")) if n else {}
    def do_GET(self):
        if self.path.split("?")[0] == "/api/config": self._send_json({**load_config(), "inbox_dir": str(get_inbox_dir())}); return
        path = urllib.parse.urlparse(self.path).path
        if path in ("/", "/index.html"):
            raw = (UI_DIR / "index.html").read_bytes()
            self.send_response(200); self.send_header("Content-Type", "text/html; charset=utf-8"); self.send_header("Content-Length", str(len(raw))); self.end_headers(); self.wfile.write(raw); return
        if path.startswith("/api/sections/"):
            wk = urllib.parse.unquote(path.split("/api/sections/", 1)[1].strip("/"))
            self._send_json({"sections": detect_extension_sections(wk)}); return
        if path == "/logo.png":
            lp = UI_DIR / "assets" / "logo.png"
            if lp.is_file():
                data = lp.read_bytes(); self.send_response(200); self.send_header("Content-Type", "image/png"); self.send_header("Content-Length", str(len(data))); self.end_headers(); self.wfile.write(data); return
            self.send_response(404); self.end_headers(); return
        if path == "/panel":
            data = (UI_DIR / "panel.html").read_bytes(); self.send_response(200); self.send_header("Content-Type", "text/html; charset=utf-8"); self.send_header("Content-Length", str(len(data))); self.end_headers(); self.wfile.write(data); return
        if path == "/api/panel/extensions":
            self._send_json(_panel_list_extensions()); return
        if path == "/editor":
            ep = UI_DIR / "editor.html"
            if ep.exists():
                b = ep.read_bytes()
                self.send_response(200)
                self.send_header("Content-Type", "text/html; charset=utf-8")
                self.send_header("Content-Length", str(len(b)))
                self.end_headers()
                self.wfile.write(b)
                return
        if path.startswith("/api/editor/tree/"):
            wk = urllib.parse.unquote(path.split("/api/editor/tree/", 1)[1].strip("/"))
            edit = WORKSPACE_DIR / wk / "src"
            if not edit.exists() or not is_safe_path(WORKSPACE_DIR, edit):
                self._send_json({"error": "No encontrada"}, 404); return
            self._send_json({"tree": _editor_build_tree(edit, edit)}); return
        if path == "/api/editor/file":
            qs = urllib.parse.parse_qs(urllib.parse.urlparse(self.path).query)
            wk = (qs.get("ws_key") or [""])[0]
            rel = (qs.get("path") or [""])[0]
            edit = WORKSPACE_DIR / wk / "src"
            target = (edit / rel).resolve()
            if not edit.exists() or not is_safe_path(edit, target) or not target.is_file():
                self._send_json({"error": "Archivo no válido o fuera del workspace"}, 404); return
            try:
                content = target.read_text(encoding="utf-8")
            except UnicodeDecodeError:
                self._send_json({"error": "Archivo binario no editable como texto."}, 400); return
            self._send_json({"ok": True, "content": content}); return
        if path == "/api/extensions":
            qs_e = urllib.parse.parse_qs(urllib.parse.urlparse(self.path).query)
            force_e = (qs_e.get("refresh") or ["0"])[0] == "1"
            self._send_json({"extensions": _get_extensions_cached(force=force_e), "config": load_config()}); return
        if path.startswith("/api/extension/"):
            wk = urllib.parse.unquote(path.split("/api/extension/", 1)[1])
            edit = WORKSPACE_DIR / wk / "src"
            if not edit.exists() or not is_safe_path(WORKSPACE_DIR, edit): self._send_json({"error": "No encontrada"}, 404); return
            xp = find_manifest_xml(edit); meta = parse_manifest_info(xp) if xp else {"links": {}}; eid = wk.split("__")[0]
            self._send_json({"ws_key": wk, "ext_id": eid, "manifest": meta, "catalog": load_catalog_entry(eid, {"links": {**scan_links_in_files(edit), **meta.get("links", {})}}), "diff": diff_workspace(wk)}); return
        self.send_error(404)
    def do_POST(self):
        path = urllib.parse.urlparse(self.path).path
        try: body = self._read_json()
        except Exception as e: self._send_json({"error": str(e)}, 400); return
        if path == "/api/editor/file":
            wk, rel, content = body.get("ws_key", ""), body.get("path", ""), body.get("content", "")
            edit = WORKSPACE_DIR / wk / "src"
            target = (edit / rel).resolve()
            if not edit.exists() or not is_safe_path(edit, target):
                self._send_json({"error": "Ruta no permitida"}, 400); return
            target.write_text(content, encoding="utf-8")
            self._send_json({"ok": True}); return
        if path == "/api/editor/export-drive":
            wk = body.get("ws_key", "")
            mode = body.get("mode", "deep")
            iss = body.get("issues")
            self._send_json(_export_audit_to_drive(wk, mode=mode, issues=iss)); return
        if path == "/api/editor/audit":
            wk = body.get("ws_key", "")
            mode = body.get("mode", "deep")
            sf = body.get("path", "")
            self._send_json(_editor_run_audit(wk, mode=mode, single_file=sf)); return
        if path == "/api/editor/lint":
            wk, rel = body.get("ws_key", ""), body.get("path", "")
            edit = WORKSPACE_DIR / wk / "src"
            target = (edit / rel).resolve()
            if not edit.exists() or not is_safe_path(edit, target) or not target.is_file():
                self._send_json({"error": "Archivo no encontrado"}, 404); return
            self._send_json(_editor_lint_file(target)); return
        if path == "/api/panel/save":
            self._send_json(_panel_save_extension(body)); return
        if path == "/api/panel/opencode":
            self._send_json(_panel_launch_opencode(body.get("prompt", ""))); return
        if path == "/api/config": save_config(body); self._send_json({"ok": True}); return
        if path == "/api/catalog/save": self._send_json({"ok": True, "catalog": save_catalog_entry(body["ext_id"], body)}); return
        if path == "/api/validate": self._send_json(validate_extension(body.get("ws_key", ""), body.get("catalog"))); return
        if path == "/api/package":
            try:
                wk_p = body.get("ws_key", "")
                build_p = package_extension(wk_p, body.get("catalog", {}))
                drive_p = _sync_zip_to_drive(wk_p)
                self._send_json({"ok": True, "build": build_p, "drive_sync": drive_p})
            except Exception as e: self._send_json({"ok": False, "error": str(e)}, 400)
            return
        self.send_error(404)
    def log_message(self, fmt, *args): sys.stderr.write(f"[PG Packager] {fmt % args}\n")

if __name__ == "__main__":
    PORT = int(os.environ.get("PG_STUDIO_PORT", "8082"))
    PORT = int(os.environ.get("PG_STUDIO_PORT", "8082"))
    server = ThreadingHTTPServer((HOST, PORT), Handler)
    print(f"PG Studio Packager activo en http://{HOST}:{PORT}")
    try: server.serve_forever()
    except KeyboardInterrupt: server.server_close()
    print(f"PG Studio Packager activo en http://{HOST}:{PORT}")
    try: server.serve_forever()
    except KeyboardInterrupt: server.server_close()

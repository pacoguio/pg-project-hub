#!/usr/bin/env bash
set -euo pipefail

APP_NAME="PG Studio"
INSTALL_DIR="${HOME}/.local/share/pg-studio"
BIN_LINK="${HOME}/.local/bin/pg-studio"
CONFIG_FILE="${HOME}/.config/pg-studio.conf"
DEFAULT_PORT="${PG_STUDIO_PORT:-8082}"

echo "Instalando ${APP_NAME} en ${INSTALL_DIR}..."
mkdir -p "${INSTALL_DIR}" "${HOME}/.local/bin" "${HOME}/.config"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
rsync -a --exclude='.git' --exclude='__pycache__' --exclude='*.pyc' "${SCRIPT_DIR}/" "${INSTALL_DIR}/"

if [ ! -f "${CONFIG_FILE}" ]; then
  echo "PG_STUDIO_PORT=${DEFAULT_PORT}" > "${CONFIG_FILE}"
fi

cat <<'LAUNCHER' > "${BIN_LINK}"
#!/usr/bin/env bash
PID_FILE="/tmp/pg-studio.pid"
PORT_FILE="/tmp/pg-studio.port"
LOG_FILE="/tmp/pg-studio.log"
CONFIG_FILE="${HOME}/.config/pg-studio.conf"
INSTALL_DIR="${HOME}/.local/share/pg-studio"

if [ -z "${PG_STUDIO_PORT:-}" ] && [ -f "${CONFIG_FILE}" ]; then
  # shellcheck disable=SC1090
  source "${CONFIG_FILE}"
fi
PORT="${PG_STUDIO_PORT:-8082}"

if [ -f "${PID_FILE}" ] && kill -0 "$(cat "${PID_FILE}")" 2>/dev/null && [ -f "${PORT_FILE}" ]; then
  ACTIVE_PORT="$(cat "${PORT_FILE}")"
  URL="http://127.0.0.1:${ACTIVE_PORT}"
  if command -v xdg-open >/dev/null 2>&1 && [ -n "${DISPLAY:-}${WAYLAND_DISPLAY:-}" ]; then
    xdg-open "${URL}" >/dev/null 2>&1 &
  fi
  echo "PG Studio ya estaba activo en: ${URL}"
  exit 0
fi

FREE_PORT="${PORT}"
while ss -ltn 2>/dev/null | grep -q ":${FREE_PORT} "; do
  FREE_PORT=$((FREE_PORT + 1))
done

if [ "${FREE_PORT}" != "${PORT}" ]; then
  echo "[INFO] El puerto ${PORT} está ocupado por otra app. Usando ${FREE_PORT}."
fi

export PG_STUDIO_PORT="${FREE_PORT}"
nohup python3 "${INSTALL_DIR}/app.py" > "${LOG_FILE}" 2>&1 &
echo $! > "${PID_FILE}"
echo "${FREE_PORT}" > "${PORT_FILE}"
sleep 1

URL="http://127.0.0.1:${FREE_PORT}"
if command -v xdg-open >/dev/null 2>&1 && [ -n "${DISPLAY:-}${WAYLAND_DISPLAY:-}" ]; then
  xdg-open "${URL}" >/dev/null 2>&1 &
fi

echo "PG Studio disponible en: ${URL} (log: ${LOG_FILE})"
LAUNCHER
chmod +x "${BIN_LINK}"

DESKTOP_DIR="${HOME}/.local/share/applications"
mkdir -p "${DESKTOP_DIR}"
cat <<DESKTOP > "${DESKTOP_DIR}/pg-studio.desktop"
[Desktop Entry]
Name=PG Studio
Comment=Packager, Editor de código y Panel PG
Exec=${BIN_LINK}
Icon=${INSTALL_DIR}/ui/assets/logo.png
Terminal=false
Type=Application
Categories=Development;
StartupNotify=true
DESKTOP

if command -v update-desktop-database >/dev/null 2>&1; then
  update-desktop-database "${DESKTOP_DIR}" 2>/dev/null || true
fi

echo "[OK] ${APP_NAME} instalado."
echo " - Configuración de puerto manual: ${CONFIG_FILE}"
echo " - Lanzador añadido al menú de aplicaciones: PG Studio"
echo " - Comando en terminal: pg-studio (o PG_STUDIO_PORT=9000 pg-studio)"

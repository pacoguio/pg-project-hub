#!/usr/bin/env bash
set -e
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
URL="http://127.0.0.1:8765"

# Si el servidor ya está escuchando, solo abre el navegador
if ! python3 -c "import socket; s=socket.create_connection(('127.0.0.1', 8765), 0.3); s.close()" 2>/dev/null; then
  nohup python3 "$DIR/app.py" >/tmp/pg-packager.log 2>&1 &
  for i in {1..20}; do
    if python3 -c "import socket; s=socket.create_connection(('127.0.0.1', 8765), 0.2); s.close()" 2>/dev/null; then
      break
    fi
    sleep 0.2
  done
fi

if command -v xdg-open >/dev/null 2>&1; then
  xdg-open "$URL" >/dev/null 2>&1 &
elif command -v sensible-browser >/dev/null 2>&1; then
  sensible-browser "$URL" >/dev/null 2>&1 &
else
  echo "Abre en tu navegador: $URL"
fi

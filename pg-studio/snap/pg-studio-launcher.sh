#!/bin/sh
set -e
APP_SRC="$SNAP/share/pg-studio"
APP_DATA="$SNAP_USER_DATA/pg-studio"
mkdir -p "$APP_DATA/catalog" "$APP_DATA/inbox"
if [ ! -f "$APP_DATA/app.py" ]; then
  cp -r "$APP_SRC/"* "$APP_DATA/"
fi
cd "$APP_DATA"
exec python3 "$APP_DATA/app.py" "$@"

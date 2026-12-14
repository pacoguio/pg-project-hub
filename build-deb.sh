#!/usr/bin/env bash
set -e
cd "$(dirname "$0")"

PKG_NAME="pg-project-hub"
VERSION="1.3.0"
ARCH="all"
BUILD_DIR="build/${PKG_NAME}_${VERSION}_${ARCH}"
DIST_DIR="dist"

rm -rf build "$DIST_DIR"
mkdir -p "$BUILD_DIR/DEBIAN" "$BUILD_DIR/usr/bin" "$BUILD_DIR/usr/share/$PKG_NAME" "$BUILD_DIR/usr/share/applications" "$BUILD_DIR/usr/share/icons/hicolor/256x256/apps" "$DIST_DIR"

cp src/pg_project_hub.py "$BUILD_DIR/usr/share/$PKG_NAME/pg_project_hub.py"
chmod 755 "$BUILD_DIR/usr/share/$PKG_NAME/pg_project_hub.py"

cat << 'INNER' > "$BUILD_DIR/usr/bin/$PKG_NAME"
#!/usr/bin/env bash
exec python3 /usr/share/pg-project-hub/pg_project_hub.py "$@"
INNER
chmod 755 "$BUILD_DIR/usr/bin/$PKG_NAME"

cp assets/pg-project-hub.desktop "$BUILD_DIR/usr/share/applications/pg-project-hub.desktop"
cp assets/pg-project-hub.png "$BUILD_DIR/usr/share/icons/hicolor/256x256/apps/pg-project-hub.png"

cat << INNER > "$BUILD_DIR/DEBIAN/control"
Package: $PKG_NAME
Version: $VERSION
Section: devel
Priority: optional
Architecture: $ARCH
Depends: python3 (>= 3.8), xdg-utils
Recommends: zenity
Maintainer: Paco Guio <contactar@pacoguio.com>
Homepage: https://pacoguio.com
Description: Gestor visual local de proyectos con integracion para asistentes de IA
 PG Project Hub es una aplicacion de escritorio ligera para Linux que permite
 visualizar, clasificar y gestionar proyectos locales de un vistazo, anotar
 incidencias y conectar cada proyecto con chats de IA en la nube o agentes
 de terminal locales.
INNER

cat << 'INNER' > "$BUILD_DIR/DEBIAN/postinst"
#!/usr/bin/env bash
set -e
gtk-update-icon-cache -f -t /usr/share/icons/hicolor >/dev/null 2>&1 || true
update-desktop-database /usr/share/applications >/dev/null 2>&1 || true
INNER
chmod 755 "$BUILD_DIR/DEBIAN/postinst"

dpkg-deb --build --root-owner-group "$BUILD_DIR" "$DIST_DIR/${PKG_NAME}_${VERSION}_${ARCH}.deb"
echo "Paquete generado en: $(pwd)/$DIST_DIR/${PKG_NAME}_${VERSION}_${ARCH}.deb"

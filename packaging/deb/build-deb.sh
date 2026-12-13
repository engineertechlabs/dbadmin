#!/usr/bin/env bash
set -euo pipefail

# Build a Debian/Ubuntu/Kali .deb package for dbadmin.
# Installs into /usr/share/dbadmin with /usr/bin/dbadmin CLI and optional Apache alias,
# and declares PHP 8.3+ and pdo_mysql/pdo_pgsql dependencies so apt installs them automatically.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
VERSION="${1:-1.0.0}"
STAGE_DIR="$(mktemp -d)"
OUT_DIR="${ROOT_DIR}/dist"
mkdir -p "$OUT_DIR"

cleanup() {
    rm -rf "$STAGE_DIR"
}
trap cleanup EXIT

PKG_ROOT="${STAGE_DIR}/dbadmin_${VERSION}_all"
mkdir -p "${PKG_ROOT}/DEBIAN" \
         "${PKG_ROOT}/usr/share/dbadmin" \
         "${PKG_ROOT}/usr/bin"
chmod 0755 "$STAGE_DIR" "$PKG_ROOT" "${PKG_ROOT}/DEBIAN" "${PKG_ROOT}/usr" "${PKG_ROOT}/usr/share" "${PKG_ROOT}/usr/share/dbadmin" "${PKG_ROOT}/usr/bin"

tar -C "$ROOT_DIR" \
    --exclude='.git' \
    --exclude='.github' \
    --exclude='dist' \
    --exclude='packaging' \
    --exclude='composer.phar' \
    --exclude='storage/connections/.vault.key' \
    --exclude='storage/connections/*.json' \
    --exclude='storage/logs/*.log' \
    --exclude='storage/tmp/*' \
    -cf - . | tar -C "${PKG_ROOT}/usr/share/dbadmin" -xf -

cat > "${PKG_ROOT}/usr/bin/dbadmin" <<'EOF'
#!/usr/bin/env bash
exec php /usr/share/dbadmin/bin/dbadmin "$@"
EOF
chmod 0755 "${PKG_ROOT}/usr/bin/dbadmin"
chmod 0755 "${PKG_ROOT}/usr/share/dbadmin/bin/dbadmin"

cat > "${PKG_ROOT}/DEBIAN/control" <<EOF
Package: dbadmin
Version: ${VERSION}
Section: database
Priority: optional
Architecture: all
Maintainer: EngineerTechLabs <engineertechlabs@users.noreply.github.com>
Homepage: https://github.com/engineertechlabs/dbadmin
Depends: php-cli (>= 2:8.3) | php8.3-cli | php, php-mysql | php8.3-mysql, php-pgsql | php8.3-pgsql, php-mbstring | php8.3-mbstring, php-xml | php8.3-xml
Description: Unified MariaDB/MySQL and PostgreSQL administration platform
 A unified, phpMyAdmin-inspired database administration tool supporting both
 MariaDB/MySQL and PostgreSQL. Works standalone via 'dbadmin serve' or with Apache.
EOF

cat > "${PKG_ROOT}/DEBIAN/postinst" <<'EOF'
#!/bin/sh
set -e
mkdir -p /usr/share/dbadmin/storage/connections /usr/share/dbadmin/storage/logs /usr/share/dbadmin/storage/tmp
if id -u www-data >/dev/null 2>&1; then
    chown -R www-data:www-data /usr/share/dbadmin/storage || true
    chmod 0770 /usr/share/dbadmin/storage /usr/share/dbadmin/storage/connections /usr/share/dbadmin/storage/logs /usr/share/dbadmin/storage/tmp
else
    chmod 0775 /usr/share/dbadmin/storage /usr/share/dbadmin/storage/connections /usr/share/dbadmin/storage/logs /usr/share/dbadmin/storage/tmp
fi

if [ -d /etc/apache2/conf-available ] && [ ! -f /etc/apache2/conf-available/dbadmin.conf ]; then
    cat > /etc/apache2/conf-available/dbadmin.conf <<'APACHE'
Alias /dbadmin /usr/share/dbadmin/public
<Directory /usr/share/dbadmin/public>
    AllowOverride All
    Require local
</Directory>
APACHE
fi
EOF
chmod 0755 "${PKG_ROOT}/DEBIAN/postinst"

dpkg-deb --build --root-owner-group "$PKG_ROOT" "${OUT_DIR}/dbadmin_${VERSION}_all.deb"
echo "Built: ${OUT_DIR}/dbadmin_${VERSION}_all.deb"

#!/usr/bin/env bash
set -euo pipefail

# Unified DB Admin — Linux & macOS Installer
# Automatically installs PHP 8.3+ (with user permission) if missing,
# then installs Unified DB Admin into XAMPP/system webroot or standalone user directory.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
AUTO_YES=0
FORWARD_ARGS=()

for arg in "$@"; do
    if [[ "$arg" == "--yes" || "$arg" == "-y" ]]; then
        AUTO_YES=1
    else
        FORWARD_ARGS+=("$arg")
    fi
done

find_php() {
    if command -v php >/dev/null 2>&1; then
        command -v php
        return 0
    fi
    if [[ -x "/opt/lampp/bin/php" ]]; then
        echo "/opt/lampp/bin/php"
        return 0
    fi
    return 1
}

install_php_with_prompt() {
    local os_name cmd_desc
    os_name="$(uname -s)"

    if [[ "$os_name" == "Darwin" ]]; then
        if command -v brew >/dev/null 2>&1; then
            cmd_desc="brew install php@8.3"
        else
            echo "PHP 8.3+ is not installed and Homebrew was not found." >&2
            echo "Install Homebrew (https://brew.sh) and run: brew install php@8.3" >&2
            exit 1
        fi
    elif command -v apt-get >/dev/null 2>&1; then
        cmd_desc="sudo apt-get update && sudo apt-get install -y php php-cli php-mysql php-pgsql php-mbstring php-xml php-zip"
    elif command -v dnf >/dev/null 2>&1; then
        cmd_desc="sudo dnf install -y php php-cli php-mysqlnd php-pgsql php-mbstring php-xml"
    elif command -v yum >/dev/null 2>&1; then
        cmd_desc="sudo yum install -y php php-cli php-mysqlnd php-pgsql php-mbstring php-xml"
    elif command -v pacman >/dev/null 2>&1; then
        cmd_desc="sudo pacman -S --noconfirm php php-pgsql"
    elif command -v zypper >/dev/null 2>&1; then
        cmd_desc="sudo zypper install -y php8 php8-mysql php8-pgsql php8-mbstring php8-openssl"
    elif command -v apk >/dev/null 2>&1; then
        cmd_desc="sudo apk add php83 php83-cli php83-pdo_mysql php83-pdo_pgsql php83-mbstring php83-openssl php83-session"
    else
        echo "PHP 8.3+ is not installed and no supported package manager was detected." >&2
        echo "Please install PHP 8.3+ with pdo_mysql, pdo_pgsql, mbstring, and openssl manually." >&2
        exit 1
    fi

    echo "PHP 8.3+ was not found on this system."
    echo "Recommended install command:"
    echo "  $cmd_desc"

    local reply="n"
    if [[ "$AUTO_YES" -eq 1 ]]; then
        reply="y"
    else
        read -r -p "Do you grant permission to install PHP now? [y/N]: " reply
    fi

    if [[ ! "$reply" =~ ^[Yy]$ ]]; then
        echo "Installation cancelled. Install PHP 8.3+ and re-run ./install.sh."
        exit 1
    fi

    if [[ "$os_name" == "Darwin" ]]; then
        brew install php@8.3
        brew link --overwrite --force php@8.3 >/dev/null 2>&1 || true
    elif command -v apt-get >/dev/null 2>&1; then
        sudo apt-get update && sudo apt-get install -y php php-cli php-mysql php-pgsql php-mbstring php-xml php-zip
    elif command -v dnf >/dev/null 2>&1; then
        sudo dnf install -y php php-cli php-mysqlnd php-pgsql php-mbstring php-xml
    elif command -v yum >/dev/null 2>&1; then
        sudo yum install -y php php-cli php-mysqlnd php-pgsql php-mbstring php-xml
    elif command -v pacman >/dev/null 2>&1; then
        sudo pacman -S --noconfirm php php-pgsql
    elif command -v zypper >/dev/null 2>&1; then
        sudo zypper install -y php8 php8-mysql php8-pgsql php8-mbstring php8-openssl
    elif command -v apk >/dev/null 2>&1; then
        sudo apk add php83 php83-cli php83-pdo_mysql php83-pdo_pgsql php83-mbstring php83-openssl php83-session
    fi
}

if ! PHP_BIN="$(find_php)"; then
    install_php_with_prompt
    PHP_BIN="$(find_php)" || {
        echo "Error: PHP installation completed but 'php' is still not in PATH." >&2
        exit 1
    }
fi

echo "Using PHP: $PHP_BIN"

"$PHP_BIN" "$SCRIPT_DIR/bin/unified-db-admin" check || {
    echo "Warning: Some recommended PHP extensions are missing (see above)." >&2
}

"$PHP_BIN" "$SCRIPT_DIR/bin/unified-db-admin" install "${FORWARD_ARGS[@]}"

BIN_DIR="${HOME}/.local/bin"
mkdir -p "$BIN_DIR"
TARGET_DIR="$("$PHP_BIN" -r '
    $out = [];
    exec(PHP_BINARY . " " . escapeshellarg($argv[1]) . " install --dry-run", $out);
    foreach ($out as $line) {
        if (str_starts_with($line, "Target ")) {
            echo trim(substr($line, strpos($line, ":") + 1));
        }
    }
' "$SCRIPT_DIR/bin/unified-db-admin")"

if [[ -n "$TARGET_DIR" && -f "$TARGET_DIR/bin/unified-db-admin" ]]; then
    cat > "$BIN_DIR/unified-db-admin" <<EOF
#!/usr/bin/env bash
exec "$PHP_BIN" "$TARGET_DIR/bin/unified-db-admin" "\$@"
EOF
    chmod +x "$BIN_DIR/unified-db-admin"
    echo "CLI launcher installed at: $BIN_DIR/unified-db-admin"
fi

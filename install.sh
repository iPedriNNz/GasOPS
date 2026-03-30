#!/bin/bash

# GasOPS Installation Script for Linux/macOS v1.1.0

set -e

echo "╔════════════════════════════════════════════════╗"
echo "║    🚀 GasOPS Automatic Installation v1.1.0      ║"
echo "╚════════════════════════════════════════════════╝"
echo ""

# Detect OS
OS="$(uname)"
if [ "$OS" == "Darwin" ]; then
    PACKAGE_MANAGER="brew"
elif [ "$OS" == "Linux" ]; then
    PACKAGE_MANAGER="apt"
else
    echo "❌ Unsupported OS"
    exit 1
fi

echo "✓ Detected: $OS"
echo ""

# Check PHP
if ! command -v php &> /dev/null; then
    echo "⚠️  Installing PHP..."
    if [ "$PACKAGE_MANAGER" == "brew" ]; then
        brew install php
    else
        sudo apt-get update && sudo apt-get install -y php php-mysql php-mbstring
    fi
fi

echo "✓ PHP: $(php -v | head -1)"
echo ""

# Create .env
if [ ! -f ".env" ]; then
    cp .env.example .env
    echo "✓ .env created"
fi

# Database setup
echo "🗄️  Setting up database..."
DB_USER=$(grep '^DB_USER=' .env | cut -d '=' -f2)
DB_PASS=$(grep '^DB_PASS=' .env | cut -d '=' -f2)
DB_NAME=$(grep '^DB_NAME=' .env | cut -d '=' -f2)

read -sp "Enter MySQL root password: " MYSQL_PASS
echo ""

mysql -u root -p"$MYSQL_PASS" <<EOF
CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON $DB_NAME.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
EOF

# Import schema
mysql -u $DB_USER -p"$DB_PASS" $DB_NAME < database.sql
echo "✓ Database imported"
echo ""

# Permissions
chmod 755 uploads/
chmod 644 .env
echo "✓ Permissions set"
echo ""

# Test connection
php << 'PHP'
<?php
require 'includes/config.php';
try {
    $pdo->query("SELECT 1");
    echo "✓ Database connection OK\n";
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
PHP

echo ""
echo "╔════════════════════════════════════════════════╗"
echo "║      ✅ Installation Complete!                 ║"
echo "╚════════════════════════════════════════════════╝"
echo ""
echo "🚀 Start server: php -S localhost:8000"
echo "🌐 Access: http://localhost:8000"
echo "🔑 Login: admin@gasops.local / admin123"
echo ""

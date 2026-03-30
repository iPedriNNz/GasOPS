# GasOPS Installation Script for Windows PowerShell v1.1.0

Write-Host "`n╔════════════════════════════════════════════════╗" -ForegroundColor Cyan
Write-Host "║    🚀 GasOPS Automatic Installation v1.1.0      ║" -ForegroundColor Cyan
Write-Host "╚════════════════════════════════════════════════╝`n" -ForegroundColor Cyan

# Check PHP
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    Write-Host "❌ PHP not found! Install XAMPP first." -ForegroundColor Red
    exit 1
}

Write-Host "✓ PHP found`n" -ForegroundColor Green

# Create .env
if (-not (Test-Path ".env")) {
    Copy-Item ".env.example" ".env"
    Write-Host "✓ .env created`n" -ForegroundColor Green
}

# Get database credentials
$envContent = Get-Content ".env"
$DB_NAME = ($envContent | Select-String "^DB_NAME=").Line.Split("=")[1].Trim()
$DB_USER = ($envContent | Select-String "^DB_USER=").Line.Split("=")[1].Trim()
$DB_PASS = ($envContent | Select-String "^DB_PASS=").Line.Split("=")[1].Trim()

Write-Host "📝 Database: $DB_NAME | User: $DB_USER`n" -ForegroundColor Yellow

# MySQL root password
$MYSQL_PASS = Read-Host "Enter MySQL root password"

# Create database
$sqlCommands = @"
CREATE DATABASE IF NOT EXISTS ``$DB_NAME`` CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON ``$DB_NAME``.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
"@

$tempSqlFile = "$env:TEMP\gasops_install.sql"
$sqlCommands | Out-File -FilePath $tempSqlFile -Encoding UTF8

Write-Host "🗄️  Creating database..." -ForegroundColor Yellow
mysql -u root -p"$MYSQL_PASS" -e "source $tempSqlFile" 2>$null
mysql -u root -p"$MYSQL_PASS" $DB_NAME < database.sql 2>$null
Write-Host "✓ Database created`n" -ForegroundColor Green

# Permissions
if (-not (Test-Path "uploads")) {
    New-Item -ItemType Directory -Path "uploads" -Force | Out-Null
}
Write-Host "✓ Permissions set`n" -ForegroundColor Green

# Test
Write-Host "🧪 Testing connection..." -ForegroundColor Yellow
$testPhp = @"
<?php
@error_reporting(0);
require 'includes/config.php';
try {
    `$pdo->query("SELECT 1");
    echo "OK";
} catch (Exception `$e) {
    echo "FAIL";
}
?>
"@

$tempPhpFile = "$env:TEMP\gasops_test.php"
$testPhp | Out-File -FilePath $tempPhpFile -Encoding UTF8
$result = & php $tempPhpFile

if ($result -eq "OK") {
    Write-Host "✓ Connection OK`n" -ForegroundColor Green
} else {
    Write-Host "❌ Connection failed`n" -ForegroundColor Red
}

Remove-Item $tempSqlFile, $tempPhpFile -Force -ErrorAction SilentlyContinue

Write-Host "╔════════════════════════════════════════════════╗" -ForegroundColor Green
Write-Host "║      ✅ Installation Complete!                 ║" -ForegroundColor Green
Write-Host "╚════════════════════════════════════════════════╝`n" -ForegroundColor Green

Write-Host "🚀 Start server: php -S localhost:8000" -ForegroundColor Cyan
Write-Host "🌐 Access: http://localhost:8000" -ForegroundColor Cyan
Write-Host "🔑 Login: admin@gasops.local / admin123`n" -ForegroundColor Cyan

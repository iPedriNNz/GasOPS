# ============================================================================
# GasOPS - Automatic Installation Script (Windows PowerShell)
# ============================================================================
# Executar: Set-ExecutionPolicy -ExecutionPolicy Bypass -Scope Process
# Depois: .\install.ps1

# Colors
function Write-Header {
    Write-Host "╔════════════════════════════════════════╗" -ForegroundColor Blue
    Write-Host "║  GasOPS Auto Installation              ║" -ForegroundColor Blue
    Write-Host "╚════════════════════════════════════════╝" -ForegroundColor Blue
}

function Write-Success {
    Write-Host "✅ $args" -ForegroundColor Green
}

function Write-Error-Custom {
    Write-Host "❌ $args" -ForegroundColor Red
}

function Write-Info {
    Write-Host "ℹ️  $args" -ForegroundColor Cyan
}

function Write-Warning-Custom {
    Write-Host "⚠️  $args" -ForegroundColor Yellow
}

# Step 1: Check Requirements
Write-Header
Write-Info "Verificando pré-requisitos..."

# Check PHP
$php = Get-Command php -ErrorAction SilentlyContinue
if ($null -eq $php) {
    Write-Error-Custom "PHP não encontrado!"
    Write-Info "Opções:"
    Write-Info "1. XAMPP: https://www.apachefriends.org/"
    Write-Info "2. WampServer: https://www.wampserver.com/"
    Write-Info "3. Laragon: https://laragon.org/"
    exit 1
}

$phpVersion = php -r 'echo PHP_VERSION;'
Write-Success "PHP $phpVersion encontrado"

# Check MySQL
$mysql = Get-Command mysql -ErrorAction SilentlyContinue
if ($null -eq $mysql) {
    Write-Warning-Custom "MySQL não encontrado localmente"
    Write-Info "Você pode usar XAMPP ou MySQL Community Server"
} else {
    Write-Success "MySQL encontrado"
}

# Check PHP Extensions
Write-Info "Verificando extensões PHP..."
$pdo = php -r 'if(!extension_loaded("pdo_mysql")) exit(1);' 2>$null
if ($LASTEXITCODE -ne 0) {
    Write-Error-Custom "Extensão pdo_mysql não encontrada!"
    Write-Info "Instale via XAMPP e edite php.ini"
    exit 1
}
Write-Success "pdo_mysql disponível"

# Step 2: Create .env file
Write-Info "Criando arquivo .env..."

if (Test-Path .env) {
    Write-Warning-Custom ".env já existe, pulando..."
} else {
    Copy-Item .env.example .env
    Write-Success ".env criado"
}

# Step 3: Configure Environment
Write-Info "Configurando variáveis de ambiente..."

$dbName = Read-Host "Nome do banco de dados [gasops_db]"
if ($dbName -eq "") { $dbName = "gasops_db" }

$dbUser = Read-Host "Usuário MySQL [root]"
if ($dbUser -eq "") { $dbUser = "root" }

$dbPass = Read-Host -AsSecureString "Senha MySQL"
$dbPassPlain = [System.Runtime.InteropServices.Marshal]::PtrToStringAuto([System.Runtime.InteropServices.Marshal]::SecureStringToCoTaskMemUnicode($dbPass))

$dbHost = Read-Host "Host MySQL [localhost]"
if ($dbHost -eq "") { $dbHost = "localhost" }

# Update .env
$content = Get-Content .env
$content = $content -replace "^DB_NAME=.*", "DB_NAME=$dbName"
$content = $content -replace "^DB_USER=.*", "DB_USER=$dbUser"
$content = $content -replace "^DB_HOST=.*", "DB_HOST=$dbHost"
$content = $content -replace "^DB_PASS=.*", "DB_PASS=$dbPassPlain"
Set-Content .env $content

Write-Success "Variáveis de ambiente configuradas"

# Step 4: Create Database
Write-Info "Criando banco de dados..."

$importDb = Read-Host "Importar schema do banco de dados? (s/n) [s]"
if ($importDb -eq "" -or $importDb -eq "s" -or $importDb -eq "S") {
    try {
        # Construct MySQL connection string
        $mysqlArgs = @("-h", $dbHost, "-u", $dbUser)
        if ($dbPassPlain -ne "") {
            $mysqlArgs += @("-p$dbPassPlain")
        }

        # Create database
        Write-Info "Criando banco de dados $dbName..."
        $query = "CREATE DATABASE IF NOT EXISTS $dbName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        & mysql @mysqlArgs -e $query 2>&1

        # Import schema
        if (Test-Path database.sql) {
            Write-Info "Importando schema..."
            Get-Content database.sql | & mysql @mysqlArgs $dbName
            Write-Success "Schema importado com sucesso"
        } else {
            Write-Error-Custom "Arquivo database.sql não encontrado!"
        }
    } catch {
        Write-Error-Custom "Erro ao criar banco de dados: $_"
        Write-Info "Você pode criar manualmente via phpMyAdmin do XAMPP"
    }
}

# Step 5: Set Permissions
Write-Info "Configurando permissões..."

$acl = Get-Acl ".env"
$acl.Access | Foreach-Object { $acl.RemoveAccessRule($_) } | Out-Null
$rule = New-Object System.Security.AccessControl.FileSystemAccessRule(
    [System.Security.Principal.NTAccount]$env:USERNAME,
    [System.Security.AccessControl.FileSystemRights]"Read,Write",
    [System.Security.AccessControl.InheritanceFlags]"None",
    [System.Security.AccessControl.PropagationFlags]"None",
    [System.Security.AccessControl.AccessControlType]"Allow"
)
$acl.AddAccessRule($rule)
Set-Acl -Path ".env" -AclObject $acl

if (-not (Test-Path "uploads")) {
    New-Item -Type Directory -Path "uploads" | Out-Null
}

Write-Success "Permissões configuradas"

# Step 6: Verify Installation
Write-Info "Verificando instalação..."

$testConnection = php -r "
require_once 'includes/config.php';
try {
    \$pdo->query('SELECT 1');
    echo 'ok';
} catch (Exception \$e) {
    echo 'erro: ' . \$e->getMessage();
}
" 2>&1

if ($testConnection -eq "ok") {
    Write-Success "Conexão com banco de dados verificada!"
} else {
    Write-Warning-Custom "Não foi possível verificar conexão com banco de dados"
    Write-Info "Verifique:"
    Write-Info "- MySQL está rodando?"
    Write-Info "- Credenciais no .env estão corretas?"
}

# Step 7: Final Instructions
Write-Host ""
Write-Header
Write-Success "Instalação completa!"
Write-Host ""
Write-Host "PRÓXIMOS PASSOS:" -ForegroundColor Yellow
Write-Host "1. Inicie o servidor:"
Write-Host "   php -S localhost:8000" -ForegroundColor Cyan
Write-Host ""
Write-Host "2. Acesse no navegador:"
Write-Host "   http://localhost:8000" -ForegroundColor Cyan
Write-Host ""
Write-Host "3. Faça login com:"
Write-Host "   Email: admin@gasops.local" -ForegroundColor Cyan
Write-Host "   Senha: admin123" -ForegroundColor Cyan
Write-Host ""
Write-Host "4. ⚠️  Altere a senha do admin após o primeiro login!" -ForegroundColor Yellow
Write-Host ""
Write-Success "Sucesso! 🎉"

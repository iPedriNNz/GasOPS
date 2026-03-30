#!/bin/bash

# ============================================================================
# GasOPS - Automatic Installation Script (Linux/macOS)
# ============================================================================

set -e

COLOR_RED='\033[0;31m'
COLOR_GREEN='\033[0;32m'
COLOR_YELLOW='\033[1;33m'
COLOR_BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Functions
print_header() {
    echo -e "${COLOR_BLUE}╔════════════════════════════════════════╗${NC}"
    echo -e "${COLOR_BLUE}║  ${COLOR_GREEN}GasOPS Auto Installation${COLOR_BLUE}           ║${NC}"
    echo -e "${COLOR_BLUE}╚════════════════════════════════════════╝${NC}"
}

print_success() {
    echo -e "${COLOR_GREEN}✅ $1${NC}"
}

print_error() {
    echo -e "${COLOR_RED}❌ $1${NC}"
}

print_info() {
    echo -e "${COLOR_BLUE}ℹ️  $1${NC}"
}

print_warning() {
    echo -e "${COLOR_YELLOW}⚠️  $1${NC}"
}

# Step 1: Check Requirements
print_header

print_info "Verificando pré-requisitos..."

# Check PHP
if ! command -v php &> /dev/null; then
    print_error "PHP não encontrado! Instale PHP 7.4+ e tente novamente"
    exit 1
fi
PHP_VERSION=$(php -r 'echo PHP_VERSION;')
print_success "PHP $PHP_VERSION encontrado"

# Check MySQL
if ! command -v mysql &> /dev/null; then
    print_warning "MySQL não encontrado localmente"
    print_info "Você pode instalar ou usar um servidor MySQL remoto"
else
    print_success "MySQL encontrado"
fi

# Check Git
if ! command -v git &> /dev/null; then
    print_warning "Git não encontrado (opcional)"
else
    print_success "Git encontrado"
fi

# Check PHP Extensions
print_info "Verificando extensões PHP..."
php -r 'if(!extension_loaded("pdo_mysql")) exit(1);' 2>/dev/null || {
    print_error "Extensão pdo_mysql não encontrada!"
    echo "Instale com:"
    echo "  Ubuntu/Debian: sudo apt install php-mysql"
    echo "  CentOS/RHEL:   sudo yum install php-mysql"
    echo "  macOS:         brew install php@8.1 && brew install php-mysql"
    exit 1
}
print_success "pdo_mysql disponível"

# Step 2: Create .env file
print_info "Criando arquivo .env..."

if [ -f ".env" ]; then
    print_warning ".env já existe, pulando..."
else
    cp .env.example .env
    print_success ".env criado"
fi

# Step 3: Configure Environment
print_info "Configurando variáveis de ambiente..."

read -p "Nome do banco de dados [gasops_db]: " DB_NAME
DB_NAME=${DB_NAME:-gasops_db}

read -p "Usuário MySQL [root]: " DB_USER
DB_USER=${DB_USER:-root}

read -sp "Senha MySQL: " DB_PASS
echo

read -p "Host MySQL [localhost]: " DB_HOST
DB_HOST=${DB_HOST:-localhost}

# Update .env
sed -i.bak "s/^DB_NAME=.*/DB_NAME=$DB_NAME/" .env
sed -i.bak "s/^DB_USER=.*/DB_USER=$DB_USER/" .env
sed -i.bak "s/^DB_HOST=.*/DB_HOST=$DB_HOST/" .env
# Para senha com caracteres especiais, usar base64
DB_PASS_ENCODED=$(echo -n "$DB_PASS" | base64)
sed -i.bak "s|^DB_PASS=.*|DB_PASS=$DB_PASS|" .env

rm -f .env.bak
print_success "Variáveis de ambiente configuradas"

# Step 4: Create Database
print_info "Criando banco de dados..."

read -p "Importar schema do banco de dados? (s/n) [s]: " IMPORT_DB
IMPORT_DB=${IMPORT_DB:-s}

if [ "$IMPORT_DB" == "s" ] || [ "$IMPORT_DB" == "S" ]; then
    MYSQL_CMD="mysql -h $DB_HOST -u $DB_USER"

    if [ -n "$DB_PASS" ]; then
        MYSQL_CMD="$MYSQL_CMD -p$DB_PASS"
    fi

    # Create database
    $MYSQL_CMD -e "CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

    # Import schema
    if [ -f "database.sql" ]; then
        $MYSQL_CMD $DB_NAME < database.sql
        print_success "Schema importado com sucesso"
    else
        print_error "Arquivo database.sql não encontrado!"
    fi
fi

# Step 5: Set Permissions
print_info "Configurando permissões..."

chmod 644 .env
chmod 755 uploads/ 2>/dev/null || mkdir -p uploads && chmod 755 uploads
chmod 644 .env.example .gitignore

print_success "Permissões configuradas"

# Step 6: Verify Installation
print_info "Verificando instalação..."

php -r "
require_once 'includes/config.php';
try {
    \$pdo->query('SELECT 1');
    echo 'Conexão com banco de dados: ✅\n';
} catch (Exception \$e) {
    echo 'Erro ao conectar: ❌ ' . \$e->getMessage() . '\n';
    exit(1);
}
" || {
    print_warning "Não foi possível verificar conexão com banco de dados"
}

# Step 7: Final Instructions
echo ""
print_header
print_success "Instalação completa!"
echo ""
echo -e "${COLOR_YELLOW}PRÓXIMOS PASSOS:${NC}"
echo "1. Inicie o servidor:"
echo "   ${COLOR_BLUE}php -S localhost:8000${NC}"
echo ""
echo "2. Acesse no navegador:"
echo "   ${COLOR_BLUE}http://localhost:8000${NC}"
echo ""
echo "3. Faça login com:"
echo "   Email: ${COLOR_BLUE}admin@gasops.local${NC}"
echo "   Senha: ${COLOR_BLUE}admin123${NC}"
echo ""
echo "4. ⚠️  Altere a senha do admin após o primeiro login!"
echo ""
echo -e "${COLOR_GREEN}Sucesso! 🎉${NC}"

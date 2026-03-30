# 🚀 Guia de Instalação - GasOPS

Aqui estão as instruções para instalar e configurar o **GasOPS** em sua máquina local ou em um servidor.

---

## 📋 Pré-requisitos

- **PHP 7.4+** (com extensões: `pdo_mysql`, `mbstring`, `fileinfo`)
- **MySQL 5.7+** ou **MariaDB 10.3+**
- **Git** (opcional, para clonar o repositório)
- **Composer** (opcional, para gerenciar dependências futuras)

---

## ⚙️ Instalação Rápida (Automática)

### Linux / macOS

```bash
# 1. Clone o repositório
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS

# 2. Execute o script de instalação
chmod +x install.sh
./install.sh
```

### Windows (PowerShell)

```powershell
# 1. Clone o repositório
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS

# 2. Execute o script de instalação
.\install.ps1
```

---

## 📝 Instalação Manual Passo a Passo

### 1️⃣ Clonar ou Baixar o Projeto

**Via Git (Recomendado):**
```bash
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS
```

**Ou baixe o ZIP:**
- Acesse: https://github.com/iPedriNNz/GasOPS/archive/refs/heads/main.zip
- Extraia para uma pasta

---

### 2️⃣ Instalar Dependências do Sistema

#### Linux (Ubuntu/Debian)

```bash
# Atualizar pacotes
sudo apt update

# Instalar PHP e extensões necessárias
sudo apt install -y php php-cli php-mysql php-mbstring php-curl php-xml

# Instalar MySQL Server (opcional, se não tiver)
sudo apt install -y mysql-server

# Iniciar MySQL (se instalado)
sudo systemctl start mysql
sudo systemctl enable mysql
```

#### Linux (CentOS/RHEL)

```bash
# Instalar PHP e extensões
sudo yum install -y php php-cli php-mysql php-mbstring php-curl php-xml

# Instalar MariaDB (opcional)
sudo yum install -y mariadb-server
sudo systemctl start mariadb
sudo systemctl enable mariadb
```

#### macOS (Homebrew)

```bash
# Instalar Homebrew se não tiver (https://brew.sh)

# Instalar PHP
brew install php@8.1

# Instalar MySQL (opcional)
brew install mysql
brew services start mysql
```

#### Windows

**Opção 1: XAMPP (Mais Fácil)**
1. Baixe: https://www.apachefriends.org/
2. Instale com XAMPP (inclui PHP + Apache + MySQL)
3. Inicie Apache e MySQL via XAMPP Control Panel
4. Coloque a pasta `GasOPS` em `C:\xampp\htdocs\`

**Opção 2: Instalação Manual**
1. Baixe PHP: https://www.php.net/downloads
2. Baixe MySQL: https://dev.mysql.com/downloads/mysql/
3. Configure variáveis de ambiente (PATH)

---

### 3️⃣ Configurar Banco de Dados

#### Linux / macOS

```bash
# Login no MySQL
mysql -u root -p

# Criar banco de dados
CREATE DATABASE gasops_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# Criar usuário (recomendado)
CREATE USER 'gasops_user'@'localhost' IDENTIFIED BY 'sua_senha_forte_aqui';
GRANT ALL PRIVILEGES ON gasops_db.* TO 'gasops_user'@'localhost';
FLUSH PRIVILEGES;

# Sair
EXIT;

# Importar arquivo database.sql
mysql -u gasops_user -p gasops_db < database.sql
```

#### Windows (MySQL Command Line Client)

```cmd
# Abra MySQL Command Line Client e execute:

CREATE DATABASE gasops_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gasops_user'@'localhost' IDENTIFIED BY 'sua_senha_forte_aqui';
GRANT ALL PRIVILEGES ON gasops_db.* TO 'gasops_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

Depois, importe o arquivo `database.sql`:
```cmd
mysql -u gasops_user -p gasops_db < database.sql
```

---

### 4️⃣ Configurar Variáveis de Ambiente

Copie o arquivo `.env.example` para `.env`:

```bash
cp .env.example .env
```

Edite `.env` com suas credenciais:

```env
# ─── DATABASE CONFIGURATION ───
DB_HOST=localhost
DB_NAME=gasops_db
DB_USER=gasops_user
DB_PASS=sua_senha_forte_aqui

# ─── SMTP CONFIGURATION (MailerSend) ───
SMTP_HOST=smtp.mailersend.net
SMTP_PORT=587
SMTP_USER=seu_email@mailersend.net
SMTP_PASS=sua_senha_smtp
SMTP_FROM=seu_email@mailersend.net
SMTP_NAME=Gasômetro Madeiras
```

### ⚠️ Importante:
- **Nunca** commit `.env` com credenciais reais
- `.env` está protegido por `.gitignore`

---

### 5️⃣ Iniciar o Servidor

#### PHP Built-in Server (Para Desenvolvimento Local)

```bash
# Na raiz do projeto, execute:
php -S localhost:8000
```

Acesse: **http://localhost:8000**

#### Apache (Em Servidor)

1. Configure o VirtualHost em `/etc/apache2/sites-available/gasops.conf`:

```apache
<VirtualHost *:80>
    ServerName seu-dominio.com
    DocumentRoot /var/www/html/GasOPS

    <Directory /var/www/html/GasOPS>
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/error.log
    CustomLog ${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
```

2. Habilite o site e rewrite:
```bash
sudo a2ensite gasops
sudo a2enmod rewrite
sudo systemctl reload apache2
```

#### XAMPP (Windows)

1. Coloque a pasta `GasOPS` em `C:\xampp\htdocs\`
2. Abra XAMPP Control Panel
3. Inicie **Apache** e **MySQL**
4. Acesse: **http://localhost/GasOPS**

---

### 6️⃣ Login Inicial

Após importar o `database.sql`, você tem um usuário padrão:

```
Email: admin@gasops.local
Senha: admin123
```

⚠️ **Altere a senha assim que fizer login!**

---

## 🔧 Verificar Instalação

Abra o terminal e execute:

### Linux / macOS
```bash
# Verificar PHP
php -v

# Verificar MySQL
mysql --version

# Verificar extensões PHP
php -m | grep -E "(pdo_mysql|mbstring)"

# Testar conexão com servidor
php -S localhost:8000 &
curl http://localhost:8000
```

### Windows (PowerShell)
```powershell
# Verificar PHP
php -v

# Verificar MySQL
mysql --version

# Iniciar servidor
php -S localhost:8000
# Acesse http://localhost:8000 no navegador
```

---

## 📁 Estrutura de Pastas

```
GasOPS/
├── admin/                    # Área administrativa
├── api/                      # Endpoints de API
├── includes/                 # Configurações e helpers
│   ├── config.php           # Carrega .env automaticamente
│   ├── security.php         # Funções de segurança
│   └── mailer.php           # Envio de emails
├── icons/                    # Ícones PWA
├── uploads/                  # Diretório para uploads
├── .env                      # Credenciais locais (NÃO COMMITAR)
├── .env.example              # Template exemplo
├── .gitignore                # Protege arquivos sensíveis
├── database.sql              # Schema do banco de dados
├── README.md                 # Documentação
└── [páginas].php            # Páginas principais
```

---

## 🚀 Próximos Passos

1. ✅ Acesse **http://localhost:8000** (ou seu domínio)
2. ✅ Faça login com `admin@gasops.local / admin123`
3. ✅ Altere a senha do admin
4. ✅ Configure usuários via painel administrativo
5. ✅ Customize as configurações de negócio

---

## 🐛 Troubleshooting

### "Connection Refused" ao conectar DB

```bash
# Verifique se MySQL está rodando
sudo systemctl status mysql    # Linux
brew services list             # macOS
# XAMPP Control Panel          # Windows

# Teste a conexão
mysql -u gasops_user -p -h localhost gasops_db
```

### "Permission Denied" em arquivo `.env`

```bash
# Corrija permissões
chmod 644 .env
chmod 644 .env.example
chmod 755 uploads/
```

### "Call to undefined function" em config.php

```bash
# Verifique se PHP versão é 7.4+
php -v

# Verifique extensões
php -m | grep pdo_mysql
```

### Erro de SMTP ao enviar email

1. Verifique credenciais em `.env`
2. Teste manualmente:
```bash
php -r "
require_once 'includes/config.php';
require_once 'includes/mailer.php';
echo sendEmail('teste@email.com', 'Teste', 'Teste');
"
```

---

## 📚 Recursos Úteis

- **Documentação Oficial PHP**: https://www.php.net/docs.php
- **MySQL Documentation**: https://dev.mysql.com/doc/
- **MailerSend Docs**: https://www.mailersend.com/developers
- **Git Basics**: https://git-scm.com/book/pt-BR/v2

---

## 🆘 Suporte

Se enfrentar problemas:

1. Verifique o arquivo `.env` está correto
2. Verifique se MySQL está rodando
3. Verifique os logs do PHP: `error_log` na raiz do projeto
4. Abra uma issue no GitHub: https://github.com/iPedriNNz/GasOPS/issues

---

**Última atualização**: Março 2026
**Versão**: 1.0.1

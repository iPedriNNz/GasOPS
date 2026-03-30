# 📖 Guia de Instalação - GasOPS

## 🚀 Instalação Automática (Recomendado)

### Linux / macOS
```bash
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS
chmod +x install.sh
./install.sh
```

### Windows (PowerShell)
```powershell
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS
Set-ExecutionPolicy -ExecutionPolicy Bypass -Scope Process
.\install.ps1
```

---

## 📋 Instalação Manual

### Passo 1: Pré-requisitos

#### Linux (Ubuntu/Debian)
```bash
sudo apt-get update
sudo apt-get install -y php php-mysql php-mbstring php-xml mysql-server
sudo systemctl start mysql
sudo systemctl enable mysql
```

#### macOS (Homebrew)
```bash
brew install php mysql
brew tap homebrew/services
brew services start mysql
```

#### Windows
1. Baixe e instale [XAMPP](https://www.apachefriends.org/download.html)
2. Durante instalação, selecione: Apache, MySQL, PHP
3. Inicie Apache e MySQL via XAMPP Control Panel

### Passo 2: Clone o Repositório

```bash
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS
```

### Passo 3: Configurar Variáveis de Ambiente

```bash
cp .env.example .env
```

Edite `.env`:
```env
DB_HOST=localhost
DB_NAME=gasops_db
DB_USER=gasops_user
DB_PASS=senha_forte_aqui

SMTP_HOST=smtp.mailersend.net
SMTP_PORT=587
SMTP_USER=seu_email@mailersend.net
SMTP_PASS=sua_senha_smtp
```

### Passo 4: Criar Banco de Dados

```bash
mysql -u root -p
```

Execute os comandos:
```sql
CREATE DATABASE gasops_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gasops_user'@'localhost' IDENTIFIED BY 'senha_forte_aqui';
GRANT ALL PRIVILEGES ON gasops_db.* TO 'gasops_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### Passo 5: Importar Schema

```bash
mysql -u gasops_user -p gasops_db < database.sql
```

### Passo 6: Configurar Permissões

#### Linux/macOS
```bash
chmod 755 uploads/
chmod 644 .env
```

#### Windows (PowerShell)
```powershell
icacls "uploads" /grant:r "$env:USERNAME:(OI)(CI)M"
```

### Passo 7: Iniciar Servidor Local

#### Integrado (PHP 7.4+)
```bash
php -S localhost:8000
```

Acesse: `http://localhost:8000`

#### Apache (Recomendado)
Configure VirtualHost apontando para o diretório do projeto.

---

## 🔑 Credenciais Padrão

Após instalação:
```
Email: admin@gasops.local
Senha: admin123
```

⚠️ **ALTERE A SENHA APÓS O PRIMEIRO LOGIN!**

---

## ✅ Verificação

Instalação bem-sucedida se:
- ✅ Site carrega em `http://localhost:8000`
- ✅ Login funciona
- ✅ Dashboard carrega sem erros
- ✅ Banco de dados conecta

---

## 🐛 Troubleshooting

| Erro | Solução |
|------|---------|
| PHP not found | `sudo apt-get install php` ou use XAMPP |
| MySQL connection refused | `sudo systemctl start mysql` |
| .env not found | `cp .env.example .env` |
| Permission denied uploads | `chmod 755 uploads/` |
| pdo_mysql not found | `sudo phpenmod pdo_mysql` |

---

## 🔄 Atualizar

```bash
git fetch origin
git checkout v1.1.1
git pull origin main
```

**Última atualização**: Março 2026 | **Versão**: 1.1.0

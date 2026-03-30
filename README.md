# GasOPS - Sistema de Agendamentos e Expedição

**GasOPS** é uma plataforma web de gestão de agendamentos e expedição desenvolvida para **Gasômetro Madeiras**. O sistema permite controle completo de pedidos, devolução, cancelamentos, monitoramento de entregas e geração de relatórios detalhados.

## 🎯 Funcionalidades Principais

- **Gestão de Pedidos**: Criação, edição, acompanhamento e arquivamento de pedidos
- **Agendamentos**: Sistema de agendamento para vendedores e expedição
- **Pedidos de Corte**: Gerenciamento específico de pedidos de corte
- **Devoluções**: Controle completo do processo de devolução de mercadorias
- **Cancelamentos**: Registro e justificativa de cancelamentos
- **OTIF (On-Time In-Full)**: Monitoramento de métrica crucial de logística
- **Dashboards**: Visualizações em tempo real com métricas de KPI
- **Auditoria**: Log completo de todas as ações do sistema
- **Gestão de Usuários**: Controle de acesso por função (vendedor, gestor, admin)
- **Exportação de Relatórios**: Geração de planilhas e relatórios em PDF

## 🏗️ Arquitetura & Tecnologias

### Stack Técnico
- **Backend**: PHP 7.4+ (Procedural)
- **Banco de Dados**: MySQL/MariaDB com PDO
- **Frontend**: HTML5, CSS3 (Tailwind CSS), JavaScript (Vanilla + Alpine.js)
- **Email**: SMTP via MailerSend
- **PWA**: Progressive Web App com manifest.json
- **Autenticação**: Session-based com PHP nativa

### Estrutura de Diretórios

```
├── admin/                  # Painel administrativo
│   ├── usuarios.php       # Gestão de usuários
│   ├── auditoria.php      # Log de auditoria
│   ├── configuracoes.php  # Configurações do sistema
│   └── ...
├── api/                    # Endpoints de API REST
│   ├── poll.php           # Polling para notificações
│   ├── pedido_info.php    # Informações de pedido
│   └── ...
├── includes/              # Arquivos de configuração e helpers
│   ├── config.php         # Configuração central (BD, timezone, etc)
│   ├── security.php       # Funções de segurança
│   ├── header.php         # Header e navegação HTML
│   ├── footer.php         # Footer HTML
│   └── mailer.php         # Serviço de envio de emails
├── icons/                 # Ícones para PWA
├── uploads/               # Diretório para uploads de arquivos
├── .htaccess             # Configurações Apache
└── [páginas].php         # Páginas principais (dashboard, pedidos, etc)
```

## 🔒 Segurança Implementada

### Defesa em Profundidade

✅ **Autenticação & Sessão**
- Login com hash bcrypt de senhas
- Session timeout automático após 2 horas de inatividade
- Regeneração de session ID após login
- Suporte a "TV Mode" com autenticação

✅ **Proteção contra Ataques**
- **CSRF Protection**: Tokens CSRF em todos os formulários
- **Brute Force Protection**:
  - Limite de 5 tentativas falhadas
  - Bloqueio automático por 15 minutos
  - Rastreamento por email
- **Input Sanitization**:
  - Validação com `filter_var()`
  - Sanitização com `htmlspecialchars()`
  - Remoção de tags HTML
  - Type hints em prepared statements
- **SQL Injection Prevention**: Uso exclusivo de Prepared Statements com PDO

✅ **Segurança de Dados**
- Prepared statements em 100% das queries
- Fetch mode seguro (FETCH_ASSOC)
- Type casting explícito
- Hash CSRF com `random_bytes(32)` + `bin2hex()`
- Comparação segura com `hash_equals()`

✅ **Auditoria & Logging**
- Log completo de todas as ações (`audit_log`)
- Captura: usuário, ação, tabela, IP, timestamp
- Retenção: 90 dias (auto-limpeza)
- Rastreamento de tentativas de login

✅ **Configuração de Servidor**
- `.htaccess` com configurações de segurança
- Timezone Brasil via Apache
- Charset UTF-8mb4 no banco de dados
- Suporte IPv4 e IPv6 (via X-Forwarded-For)

✅ **Automação de Segurança**
- Arquivamento automático de pedidos completos > 7 dias
- Limpeza automática de notificações antigas
- Auto-entregar pedidos respeitando fim de semana
- Cron probabilístico (~5% por request)

## 📊 Principais Módulos

### 📦 Gestão de Pedidos
- `todos_pedidos.php` - Listagem completa com filtros
- `detalhes_pedido.php` - Visualização detalhada
- `editar_pedido.php` - Edição de dados
- `cadastro_pedido.php` - Criação de novo pedido

### 📋 Pedidos de Corte
- `pedidos_corte.php` - Dashboard específico
- `cadastro_pedido_corte.php` - Criação
- `detalhes_pedido_corte.php` - Detalhes com histórico

### 🔄 Devoluções & Cancelamentos
- `devolucoes.php` - Gestão de devoluções
- `cancelamentos.php` - Gestão de cancelamentos
- Motivos customizáveis via admin

### 📈 Dashboards & Relatórios
- `dashboard_geral.php` - Dashboard principal (KPIs gerais)
- `dashboard_agendamentos.php` - Agendamentos pendentes
- `dashboard_otif.php` - Métrica On-Time In-Full
- `dashboard_cancelamentos.php` - Análise de cancelamentos
- `relatorio_diario.php` - Relatório diário detalhado

### 👥 Gestão Administrativa
- `admin/usuarios.php` - CRUD de usuários
- `admin/auditoria.php` - Visualização de auditoria
- `admin/motoristas.php` - Gestão de motoristas
- `admin/rotas.php` - Gestão de rotas
- `admin/configuracoes.php` - Parâmetros do sistema

## 🚀 Instalação & Setup

### Pré-requisitos
- PHP 7.4 ou superior
- MySQL/MariaDB 5.7+
- Servidor Apache com mod_rewrite

### Variáveis de Ambiente

Crie um arquivo `.env` (copie de `.env.example`):

```bash
cp .env.example .env
```

Configure credenciais:
```env
DB_HOST=seu_host_mysql
DB_NAME=seu_banco_dados
DB_USER=seu_usuario_mysql
DB_PASS=sua_senha_mysql
SMTP_USER=seu_email_mailersend
SMTP_PASS=sua_senha_smtp
```

**⚠️ IMPORTANTE**: Nunca commitar `.env` com credenciais reais. Use `.env.example` como template.

### Setup do Banco de Dados

1. Crie o banco de dados MySQL
2. Importe o schema (se disponível em SQL)
3. Configure credenciais em `includes/config.php` ou `.env`

### Verificação de Acesso
- Acesse: `http://seu-servidor/index.php`
- Login padrão: Verificar com administrador
- Dashboard: `http://seu-servidor/dashboard.php`

## 🔄 Automações & Cron Jobs

O sistema possui automação via probabilidade (~5% por requisição):

- **Daily Stats**: Snapshot de métricas diárias
- **Auto-Delivery**: Pedidos em rota → entregue ao atingir prazo
- **Auto-Archiving**: Pedidos completos > 7 dias → arquivado
- **Cleanup**: Limpeza de notificações e auditoria antigas

## 📱 PWA - Progressive Web App

Aplicação configurada como PWA:
- Manifesto em `manifest.json`
- Ícones para múltiplos dispositivos (72px até 512px)
- Suporte para instalação em home screen
- Tema color: Laranja (#f97316)

## 📧 Notificações por Email

- Integração com **MailerSend**
- Sending via `includes/mailer.php`
- Casos de uso: Confirmações, Alertas, Relatórios
- Rastreamento através de `notificacoes` table

## 🛠️ Desenvolvimento

### Adição de Novas Páginas

1. Criar arquivo `.php` na raiz ou subdiretório
2. Incluir requirement: `require_once 'includes/config.php'`
3. Verificar autenticação (se necessário)
4. Incluir headers com: `include 'includes/header.php'`
5. Incluir footers com: `include 'includes/footer.php'`

### Padrões de Segurança

Sempre usar:
- Prepared statements: `$pdo->prepare("... ? ...")->execute([...])`
- Sanitização: `sanitizeString()`, `sanitizeEmail()`
- CSRF tokens em formulários: `<?= csrfField() ?>`
- Validação CSRF: `validateCsrfToken($_POST['csrf_token'])`

## 📝 Convention Over Configuration

- Naming: `snake_case` para banco de dados, `camelCase` para JavaScript
- Timestamps: UTC+0 no DB, exibição em São Paulo (UTC-3)
- Status: Estados pré-definidos (`agendado_vendedor`, `em_rota`, `entregue`, etc)
- Roles: `vendedor`, `gestor`, `admin` (com permissões implícitas)

## 🐛 Troubleshooting

### Conexão com Banco de Dados
```php
// Teste em debug
try {
    echo $pdo->query("SELECT 1")->fetch()[0];
} catch (PDOException $e) {
    var_dump($e->getMessage());
}
```

### Session Timeout
- Padrão: 2 horas
- Configurar em `includes/config.php` linha 13

### Envio de Emails
- Verificar credenciais SMTP em `includes/config.php`
- Testar com: `php includes/mailer.php`

## 📞 Suporte & Contato

- **Desenvolvedor**: iPedriNNz
- **Projeto**: [GitHub](https://github.com/iPedriNNz/GasOPS)
- **Status**: Em desenvolvimento ativo

## 📄 Licença

Este projeto é fechado e propriedade de **Gasômetro Madeiras**.
Proibida reprodução, distribuição ou uso comercial sem autorização.

---

**Última atualização**: Março 2026
**Versão**: 1.0.0 (Initial Release)

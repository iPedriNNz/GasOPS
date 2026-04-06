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
- **CSRF Protection**: Tokens CSRF em todos os formulários POST
- **Brute Force Protection**:
  - Limite de 5 tentativas falhadas no login
  - Bloqueio automático por 15 minutos
  - Rastreamento por email de usuário
- **Input Sanitization**:
  - Validação com `filter_var()` e funções customizadas
  - Sanitização com `htmlspecialchars()` em todas as saídas
  - Remoção de tags HTML perigosas
  - Type hints e casting explícito em prepared statements
- **SQL Injection Prevention**: Uso exclusivo de Prepared Statements com PDO
- **XSS Prevention**: Escape adequado de dados em templates
- **File Upload Security**: Validação de extensão e tamanho de arquivos

✅ **Segurança de Dados**
- Prepared statements em 100% das queries SQL
- Fetch mode seguro (FETCH_ASSOC)
- Type casting explícito em parâmetros
- Hash CSRF com `random_bytes(32)` + `bin2hex()`
- Comparação segura com `hash_equals()`
- Sanitização de email com `filter_var(FILTER_SANITIZE_EMAIL)`

✅ **Auditoria & Logging**
- Log completo de todas as ações (`audit_log`)
- Captura: usuário, ação, tabela, IP, timestamp
- Retenção: 90 dias (auto-limpeza)
- Rastreamento de tentativas de login falhadas

✅ **Configuração de Segurança**
- Credenciais carregadas via variáveis de ambiente (`.env`)
- `.env` nunca é commitado no Git
- Suporte para múltiplos ambientes (local, staging, production)
- Timezone Brasil configurado automaticamente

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
- `dashboard_otif.php` - Métrica On-Time In-Full com gráficos avançados
- `dashboard_cancelamentos.php` - Análise de cancelamentos
- `dashboard_devolucoes.php` - Controle de devoluções
- `relatorio_expedicao_diario.php` - Relatório diário detalhado
- `exportar_otif.php` - Exportação de relatórios OTIF em PDF

### 👥 Gestão Administrativa
- `admin/usuarios.php` - CRUD de usuários
- `admin/auditoria.php` - Visualização de auditoria
- `admin/motoristas.php` - Gestão de motoristas
- `admin/rotas.php` - Gestão de rotas
- `admin/configuracoes.php` - Parâmetros do sistema

### 🔍 Sistema de Busca Global
- Busca integrada no header (`busca.php`)
- Modal automático para mapas OTIF
- Pesquisa "Ver Tudo" sem filtros de data
- Resultados categorizados por tipo

## 🚀 Instalação & Setup

### 📋 Pré-requisitos
- **PHP 7.4+** (com extensões: `pdo_mysql`, `mbstring`)
- **MySQL 5.7+** ou **MariaDB 10.3+**
- **Git** (opcional)
- **Composer** (opcional)

### ⚡ Instalação Rápida (Recomendado)

#### Linux / macOS
```bash
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS
chmod +x install.sh
./install.sh
```

#### Windows (PowerShell)
```powershell
git clone https://github.com/iPedriNNz/GasOPS.git
cd GasOPS
Set-ExecutionPolicy -ExecutionPolicy Bypass -Scope Process
.\install.ps1
```

#### Manual
1. Abra o arquivo **`INSTALL.md`** para instruções passo a passo
2. Use o script correspondente ao seu SO

### 🔑 Credenciais Iniciais

Após a instalação, acesse com:
```
Email: admin@gasops.local
Senha: admin123
```

⚠️ **Altere a senha após o primeiro login!**

### 📁 Arquivos de Instalação

- **`INSTALL.md`** - Guia completo com instruções para todos os SOs
- **`install.sh`** - Script automático para Linux/macOS
- **`install.ps1`** - Script automático para Windows PowerShell
- **`database.sql`** - Schema do banco de dados com dados iniciais

### 🔐 Variáveis de Ambiente

O arquivo `.env` contém credenciais sensíveis:

```env
DB_HOST=localhost
DB_NAME=gasops_db
DB_USER=gasops_user
DB_PASS=sua_senha_aqui

SMTP_HOST=smtp.mailersend.net
SMTP_PORT=587
SMTP_USER=seu_email@mailersend.net
SMTP_PASS=sua_senha_smtp
```

**✅ SEGURANÇA:**
- `.env` está **protegido** por `.gitignore` (nunca commitado)
- `.env.example` é um template público para referência
- Use o script `install.sh` ou `install.ps1` para gerar `.env` automaticamente

### 🗄️ Banco de Dados

O arquivo **`database.sql`** contém:
- ✅ Schema completo de todas as tabelas
- ✅ Índices para performance
- ✅ Dados iniciais (usuário admin + motivos)
- ✅UTF-8MB4 para caracteres especiais

O script de instalação importa automaticamente.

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

## 📚 Recursos Adicionais

- **GitHub**: https://github.com/iPedriNNz/GasOPS
- **Releases**: https://github.com/iPedriNNz/GasOPS/releases
- **Issues**: https://github.com/iPedriNNz/GasOPS/issues

## 🐛 Troubleshooting Rápido

| Problema | Solução |
|----------|---------|
| "PHP not found" | Instale PHP 7.4+ via apt/brew/XAMPP |
| "MySQL connection refused" | Inicie MySQL (systemctl start mysql) |
| ".env não existe" | Execute `cp .env.example .env` |
| "Permission denied" | Execute `chmod 755 uploads/` |
| "pdo_mysql not found" | Instale extensão via apt/brew |

Veja **`INSTALL.md`** para troubleshooting completo.

## 📞 Suporte & Contato

- **Desenvolvedor**: iPedriNNz
- **Projeto**: [GitHub](https://github.com/iPedriNNz/GasOPS)
- **Status**: Em desenvolvimento ativo
- **Issues**: https://github.com/iPedriNNz/GasOPS/issues

## 📄 Licença

Este projeto é fechado e propriedade de **Gasômetro Madeiras**.
Proibida reprodução, distribuição ou uso comercial sem autorização.

---

**Última atualização**: Abril 2026
**Versão**: 1.3.0 (Security Enhancements & Bug Fixes)
**Versioning**: Git Tags - `v1.0.0`, `v1.0.1`, `v1.1.0`, `v1.2.0`, `v1.3.0`

## 🆕 Últimas Atualizações (v1.3.0)

### ✨ Novas Funcionalidades
- **Sistema de Busca Global**: Busca integrada no header com resultados categorizados
- **Modal Automático OTIF**: Abrir detalhes de mapa diretamente da busca
- **Dashboard OTIF Aprimorado**: Gráficos de "Ticket Médio por Rota" mostrando todas as rotas
- **Aba Divergências Inteligente**: Carregamento automático de dados ao navegar
- **Pesquisa "Ver Tudo"**: Busca abrangente sem restrições de data

### 🐛 Correções Críticas
- **Erro 500 no botão "Ver Tudo"**: Corrigido problema de queries SQL inválidas
- **Modal não abria da busca**: Implementado parâmetro `modal_detalhes` na URL
- **Aba Divergências vazia**: Carregamento automático ao clicar na aba
- **Gráfico OTIF incompleto**: Todas as rotas agora aparecem no "Ticket Médio por Rota"

### 🔒 Melhorias de Segurança
- **Proteção CSRF Completa**: Tokens implementados em todos os formulários POST
- **Brute Force Protection**: Sistema ativo no login com bloqueio automático
- **Sanitização Aprimorada**: Validação robusta de entrada com funções customizadas
- **Prevenção XSS**: Escape adequado em todas as saídas HTML
- **Segurança de Upload**: Validação de arquivos com limites de tamanho e extensão

### 🔧 Melhorias Técnicas
- **Queries SQL robustas**: Lógica condicional para cláusulas WHERE vazias
- **UX aprimorada**: Navegação fluida entre abas do modal OTIF
- **Performance**: Otimização de queries com LEFT JOIN e COALESCE
- **Segurança**: Manutenção de prepared statements em todas as queries

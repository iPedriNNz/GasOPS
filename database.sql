-- ============================================================================
-- GasOPS Database Schema - Modelo Base para Testes
-- ============================================================================
-- Importar este arquivo em seu MySQL/MariaDB para criar a estrutura
-- Recomendado: Um banco de dados novo para testes locais

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- ============================================================================
-- TABELA: usuarios
-- ============================================================================
CREATE TABLE `usuarios` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `nome` VARCHAR(255) NOT NULL,
    `email` VARCHAR(255) UNIQUE NOT NULL,
    `senha` VARCHAR(255) NOT NULL,
    `apelido` VARCHAR(100),
    `role` ENUM('vendedor', 'gestor', 'admin') DEFAULT 'vendedor',
    `aprovado` BOOLEAN DEFAULT FALSE,
    `tv_mode` BOOLEAN DEFAULT FALSE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: pedidos
-- ============================================================================
CREATE TABLE `pedidos` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `numero_pedido` VARCHAR(50) UNIQUE NOT NULL,
    `cliente` VARCHAR(255) NOT NULL,
    `status` ENUM('agendado_vendedor', 'agendado_expedicao', 'em_rota', 'entregue') DEFAULT 'agendado_vendedor',
    `data_fechamento` DATE,
    `data_criacao` DATE DEFAULT CURRENT_DATE,
    `hora_entrega` TIMESTAMP NULL,
    `motorista_id` INT,
    `rota_id` INT,
    `observacoes` TEXT,
    `arquivado` BOOLEAN DEFAULT FALSE,
    `arquivado_em` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_numero (numero_pedido),
    INDEX idx_status (status),
    INDEX idx_data_fechamento (data_fechamento),
    INDEX idx_motorista (motorista_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: pedidos_corte
-- ============================================================================
CREATE TABLE `pedidos_corte` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `numero_pedido` VARCHAR(50) UNIQUE NOT NULL,
    `descricao` TEXT NOT NULL,
    `status` ENUM('pendente', 'em_rota', 'carregado', 'cancelado') DEFAULT 'pendente',
    `data_solicitacao` DATE DEFAULT CURRENT_DATE,
    `carregado_em` TIMESTAMP NULL,
    `observacoes` TEXT,
    `arquivado` BOOLEAN DEFAULT FALSE,
    `arquivado_em` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_numero (numero_pedido),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: cancelamentos
-- ============================================================================
CREATE TABLE `cancelamentos` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `pedido_id` INT NOT NULL,
    `motivo_id` INT,
    `motivo_texto` TEXT,
    `status` ENUM('pendente', 'cancelado', 'devolvido', 'rejeitado') DEFAULT 'pendente',
    `solicitado_por` INT,
    `liberado_por` INT,
    `finalizado_em` TIMESTAMP NULL,
    `liberado_em` TIMESTAMP NULL,
    `arquivado` BOOLEAN DEFAULT FALSE,
    `arquivado_em` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: devolucoes
-- ============================================================================
CREATE TABLE `devolucoes` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `pedido_id` INT NOT NULL,
    `motivo_id` INT,
    `motivo_texto` TEXT,
    `status` ENUM('pendente', 'devolvido', 'reembolsado', 'rejeitado') DEFAULT 'pendente',
    `solicitado_por` INT,
    `recebido_por` INT,
    `recebido_em` TIMESTAMP NULL,
    `reembolsado_em` TIMESTAMP NULL,
    `arquivado` BOOLEAN DEFAULT FALSE,
    `arquivado_em` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: motoristas
-- ============================================================================
CREATE TABLE `motoristas` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `nome` VARCHAR(255) NOT NULL,
    `telefone` VARCHAR(20),
    `veiculo` VARCHAR(255),
    `placa` VARCHAR(20),
    `ativo` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: rotas
-- ============================================================================
CREATE TABLE `rotas` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `nome` VARCHAR(255) NOT NULL,
    `descricao` TEXT,
    `cidade` VARCHAR(255),
    `ativa` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: motivos_cancelamento
-- ============================================================================
CREATE TABLE `motivos_cancelamento` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `descricao` VARCHAR(255) NOT NULL UNIQUE,
    `ativo` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: motivos_otif
-- ============================================================================
CREATE TABLE `motivos_otif` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `descricao` VARCHAR(255) NOT NULL UNIQUE,
    `tipo` ENUM('delay', 'incomplete') DEFAULT 'delay',
    `ativo` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: notificacoes
-- ============================================================================
CREATE TABLE `notificacoes` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `usuario_id` INT,
    `titulo` VARCHAR(255) NOT NULL,
    `mensagem` TEXT NOT NULL,
    `tipo` ENUM('info', 'warning', 'error', 'success') DEFAULT 'info',
    `lida` BOOLEAN DEFAULT FALSE,
    `lida_em` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario_id),
    INDEX idx_lida (lida)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: audit_log
-- ============================================================================
CREATE TABLE `audit_log` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `usuario_id` INT,
    `acao` VARCHAR(255) NOT NULL,
    `tabela` VARCHAR(100),
    `registro_id` INT,
    `detalhe` TEXT,
    `ip` VARCHAR(45),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario_id),
    INDEX idx_acao (acao),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABELA: pedidos_stats (Daily snapshots)
-- ============================================================================
CREATE TABLE `pedidos_stats` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `data_ref` DATE UNIQUE NOT NULL,
    `total` INT DEFAULT 0,
    `entregues` INT DEFAULT 0,
    `atrasados` INT DEFAULT 0,
    `em_rota` INT DEFAULT 0,
    `agendado_vendedor` INT DEFAULT 0,
    `agendado_expedicao` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_data (data_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DADOS INICIAIS (SEMENTES)
-- ============================================================================

-- Usuário admin padrão (senha: admin123)
INSERT INTO `usuarios` (nome, email, senha, role, aprovado) VALUES
('Administrador', 'admin@gasops.local', '$2y$10$YJgzjx8Y6j.x8Z9K9xZ9x.z9xZ9xZ9xZ9xZ9xZ9xZ9xZ9xZ9xZ9xO', 'admin', TRUE);

-- Motivos de cancelamento
INSERT INTO `motivos_cancelamento` (descricao) VALUES
('Cliente solicitou'),
('Falta de estoque'),
('Endereço inválido'),
('Recusado pelo cliente'),
('Problemas logísticos');

-- Motivos OTIF
INSERT INTO `motivos_otif` (descricao, tipo) VALUES
('Trânsito intenso', 'delay'),
('Problema no veículo', 'delay'),
('Pedido incompleto', 'incomplete'),
('Mais itens solicitados', 'incomplete');

-- Motoristas exemplo
INSERT INTO `motoristas` (nome, telefone, veiculo, placa) VALUES
('João Silva', '(11) 99999-0001', 'Kombi', 'ABC-1234'),
('Maria Santos', '(11) 99999-0002', 'Caminhão', 'DEF-5678');

-- Rotas exemplo
INSERT INTO `rotas` (nome, descricao, cidade) VALUES
('Zona Norte', 'Região norte da capital', 'São Paulo'),
('Zona Sul', 'Região sul da capital', 'São Paulo'),
('Interior', 'Cidades do interior', 'Região Metropolitana');

-- ============================================================================
-- FIM DO SCRIPT
-- ============================================================================
-- Após importar, execute:
-- 1. Altere a senha do admin: UPDATE usuarios SET senha='NOVA_SENHA_HASH' WHERE id=1
-- 2. Configure as variáveis em .env com os dados corretos
-- ============================================================================

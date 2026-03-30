-- GasOPS Database Schema v1.1.0
-- UTF-8MB4 Encoding

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- ─────────────────────────────────────────────────────
-- usuarios
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(255) NOT NULL,
  `apelido` VARCHAR(100),
  `email` VARCHAR(255) UNIQUE NOT NULL,
  `senha` VARCHAR(255) NOT NULL,
  `role` ENUM('vendedor','gestor','admin') NOT NULL DEFAULT 'vendedor',
  `aprovado` TINYINT(1) DEFAULT 0,
  `tv_mode` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_email (email),
  INDEX idx_role (role),
  INDEX idx_aprovado (aprovado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- pedidos
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `pedidos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `numero_pedido` VARCHAR(50) UNIQUE NOT NULL,
  `cliente` VARCHAR(255),
  `status` ENUM('agendado_vendedor','agendado_expedicao','em_rota','entregue') DEFAULT 'agendado_vendedor',
  `data_fechamento` DATE,
  `data_entrega` DATE,
  `hora_entrega` DATETIME,
  `motorista_id` INT,
  `rota_id` INT,
  `observacoes` TEXT,
  `arquivado` TINYINT(1) DEFAULT 0,
  `arquivado_em` DATETIME,
  `created_by` INT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_numero_pedido (numero_pedido),
  INDEX idx_status (status),
  INDEX idx_data_fechamento (data_fechamento),
  INDEX idx_arquivado (arquivado),
  FOREIGN KEY (created_by) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- pedidos_corte
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `pedidos_corte` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `numero_pedido` VARCHAR(50) UNIQUE NOT NULL,
  `status` ENUM('pendente','em_rota','carregado','cancelado') DEFAULT 'pendente',
  `cliente` VARCHAR(255),
  `observacoes` TEXT,
  `carregado_em` DATETIME,
  `arquivado` TINYINT(1) DEFAULT 0,
  `arquivado_em` DATETIME,
  `created_by` INT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_numero_pedido (numero_pedido),
  INDEX idx_status (status),
  INDEX idx_arquivado (arquivado),
  FOREIGN KEY (created_by) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- cancelamentos
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `cancelamentos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `numero_pedido` VARCHAR(50),
  `motivo_id` INT,
  `motivo_custom` VARCHAR(255),
  `status` ENUM('solicitado','cancelado','devolvido','rejeitado') DEFAULT 'solicitado',
  `liberado_em` DATETIME,
  `finalizado_em` DATETIME,
  `observacoes` TEXT,
  `arquivado` TINYINT(1) DEFAULT 0,
  `arquivado_em` DATETIME,
  `requested_by` INT,
  `approved_by` INT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_numero_pedido (numero_pedido),
  INDEX idx_status (status),
  INDEX idx_arquivado (arquivado),
  FOREIGN KEY (requested_by) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (approved_by) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- devolucoes
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `devolucoes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `numero_pedido` VARCHAR(50),
  `cliente` VARCHAR(255),
  `motivo` VARCHAR(255),
  `status` ENUM('registrada','em_transito','recebida','processada') DEFAULT 'registrada',
  `recebida_em` DATETIME,
  `processada_em` DATETIME,
  `observacoes` TEXT,
  `arquivado` TINYINT(1) DEFAULT 0,
  `arquivado_em` DATETIME,
  `created_by` INT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_numero_pedido (numero_pedido),
  INDEX idx_status (status),
  INDEX idx_arquivado (arquivado),
  FOREIGN KEY (created_by) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- motivos_cancelamento
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `motivos_cancelamento` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(255) NOT NULL UNIQUE,
  `descricao` TEXT,
  `ativo` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- motivos_otif
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `motivos_otif` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(255) NOT NULL UNIQUE,
  `categoria` ENUM('atraso','incompletude','ambos') DEFAULT 'ambos',
  `descricao` TEXT,
  `ativo` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- rotas
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `rotas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(100) NOT NULL UNIQUE,
  `descricao` TEXT,
  `ativo` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- motoristas
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `motoristas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(255) NOT NULL,
  `telefone` VARCHAR(20),
  `email` VARCHAR(255),
  `veiculo` VARCHAR(255),
  `placa` VARCHAR(20),
  `rota_id` INT,
  `ativo` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_nome (nome),
  INDEX idx_ativo (ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- audit_log
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id` INT,
  `acao` VARCHAR(100),
  `tabela` VARCHAR(50),
  `registro_id` INT,
  `detalhe` TEXT,
  `ip` VARCHAR(45),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_usuario_id (usuario_id),
  INDEX idx_created_at (created_at),
  INDEX idx_tabela (tabela)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- notificacoes
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `notificacoes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id` INT,
  `titulo` VARCHAR(255),
  `mensagem` TEXT,
  `tipo` ENUM('info','warning','error','success') DEFAULT 'info',
  `lida` TINYINT(1) DEFAULT 0,
  `lida_em` DATETIME,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_usuario_id (usuario_id),
  INDEX idx_lida (lida),
  INDEX idx_created_at (created_at),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- pedidos_stats
-- ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `pedidos_stats` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `data_ref` DATE UNIQUE NOT NULL,
  `total` INT DEFAULT 0,
  `entregues` INT DEFAULT 0,
  `atrasados` INT DEFAULT 0,
  `em_rota` INT DEFAULT 0,
  `agendado_vendedor` INT DEFAULT 0,
  `agendado_expedicao` INT DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_data_ref (data_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────
-- DADOS INICIAIS
-- ─────────────────────────────────────────────────────

-- Usuário Admin (senha: admin123)
INSERT IGNORE INTO `usuarios`
  (`nome`, `apelido`, `email`, `senha`, `role`, `aprovado`)
VALUES
  ('Administrador', 'Admin', 'admin@gasops.local', '$2y$10$YIjlrBWx2D2Y.qV1Z9v.K.CqDXr/8p0ZY.4T8q7Q9K7L8M0N1P2Q3', 'admin', 1);

-- Motivos de Cancelamento
INSERT IGNORE INTO `motivos_cancelamento` (`nome`, `descricao`) VALUES
  ('Cliente Cancelou', 'Cancelamento solicitado pelo cliente'),
  ('Falta de Estoque', 'Produto fora de estoque'),
  ('Erro de Pedido', 'Erro ao processar o pedido'),
  ('Endereço Inválido', 'Endereço de entrega inválido'),
  ('Cliente Não Respondeu', 'Tentativas de contato sem sucesso'),
  ('Duplicado', 'Pedido duplicado no sistema'),
  ('Outro', 'Outro motivo não especificado');

-- Motivos de OTIF
INSERT IGNORE INTO `motivos_otif` (`nome`, `categoria`, `descricao`) VALUES
  ('Trânsito', 'atraso', 'Atraso devido a congestionamento'),
  ('Problema Mecânico', 'atraso', 'Veículo com problema mecânico'),
  ('Item Faltante', 'incompletude', 'Um ou mais itens não foram entregues'),
  ('Erro de Picking', 'incompletude', 'Erro ao separar os produtos'),
  ('Endereço Não Localizado', 'atraso', 'Dificuldade em localizar o endereço');

-- Rotas Padrão
INSERT IGNORE INTO `rotas` (`nome`, `descricao`) VALUES
  ('Rota A - Centro', 'Distribuição região central'),
  ('Rota B - Zona Norte', 'Distribuição zona norte'),
  ('Rota C - Zona Sul', 'Distribuição zona sul');

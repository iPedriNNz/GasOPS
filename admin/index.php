<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}
?>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'; ?>

<h1 class="text-3xl font-bold mb-8 text-[var(--primary)]">Painel Administrativo</h1>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    <!-- Card Usuários -->
    <a href="usuarios.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-users text-5xl text-[var(--primary)] mb-4"></i>
        <h2 class="text-2xl font-bold">Gerenciar Usuários</h2>
        <p class="text-gray-400 mt-2">Aprovar, editar roles, excluir</p>
    </a>

    <!-- Card Rotas -->
    <a href="rotas.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-route text-5xl text-[var(--primary)] mb-4"></i>
        <h2 class="text-2xl font-bold">Gerenciar Rotas</h2>
        <p class="text-gray-400 mt-2">Adicionar, editar, remover rotas</p>
    </a>

    <!-- Card Motivos Cancelamento -->
    <a href="motivos_cancelamento.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-list-check text-5xl text-red-400 mb-4"></i>
        <h2 class="text-2xl font-bold">Motivos de Cancelamento</h2>
        <p class="text-gray-400 mt-2">Gerenciar motivos disponíveis para vendedores</p>
    </a>

    <!-- Card Motivos OTIF -->
    <a href="motivos_otif.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-triangle-exclamation text-5xl text-yellow-400 mb-4"></i>
        <h2 class="text-2xl font-bold">Motivos de Divergência</h2>
        <p class="text-gray-400 mt-2">Motivos de divergência nos mapas OTIF</p>
    </a>

    <!-- Card Auditoria -->
    <a href="auditoria.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-shield-halved text-5xl text-blue-400 mb-4"></i>
        <h2 class="text-2xl font-bold">Log de Auditoria</h2>
        <p class="text-gray-400 mt-2">Histórico de acessos e alterações</p>
        <p class="text-gray-400 mt-2">Gerenciar motivos disponíveis para vendedores</p>
    </a>

    <!-- Card Configurações -->
    <a href="configuracoes.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-cog text-5xl text-[var(--primary)] mb-4"></i>
        <h2 class="text-2xl font-bold">Configurações do App</h2>
        <p class="text-gray-400 mt-2">Logo, nome, cores</p>
    </a>

    <!-- Card Avisos -->
    <a href="avisos.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-bullhorn text-5xl text-orange-400 mb-4"></i>
        <h2 class="text-2xl font-bold">Avisos do Sistema</h2>
        <p class="text-gray-400 mt-2">Criar e gerenciar avisos exibidos ao logar</p>
    </a>

    <!-- Card Motoristas -->
    <a href="motoristas.php" class="bg-gray-800 p-8 rounded-xl shadow-xl hover:bg-gray-700 transition text-center">
        <i class="fas fa-truck text-5xl text-purple-400 mb-4"></i>
        <h2 class="text-2xl font-bold">Motoristas</h2>
        <p class="text-gray-400 mt-2">Cadastrar motoristas, placas e capacidade</p>
    </a>
</div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
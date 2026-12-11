<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Backoffice — Painel de Gestão';

$totals = [
    'products' => (int) $pdo->query("SELECT COUNT(*) FROM Products")->fetchColumn(),
    'categories' => (int) $pdo->query("SELECT COUNT(*) FROM Categories")->fetchColumn(),
    'stores' => (int) $pdo->query("SELECT COUNT(*) FROM Stores")->fetchColumn(),
    'customers' => (int) $pdo->query("SELECT COUNT(*) FROM Customers")->fetchColumn(),
    'orders' => (int) $pdo->query("SELECT COUNT(*) FROM Orders")->fetchColumn(),
    'users' => (int) $pdo->query("SELECT COUNT(*) FROM Users")->fetchColumn(),
];

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Área de Gestão — Dashboard</h1>
<p>Bem-vindo, <strong><?= htmlspecialchars($_SESSION['user_name'] ?? 'Admin') ?></strong>.</p>

<hr>

<h2>Resumo do Sistema</h2>
<ul>
    <li>Produtos: <strong><?= $totals['products'] ?></strong></li>
    <li>Categorias: <strong><?= $totals['categories'] ?></strong></li>
    <li>Lojas: <strong><?= $totals['stores'] ?></strong></li>
    <li>Clientes: <strong><?= $totals['customers'] ?></strong></li>
    <li>Encomendas: <strong><?= $totals['orders'] ?></strong></li>
    <li>Utilizadores: <strong><?= $totals['users'] ?></strong></li>
</ul>

<hr>

<h2>Módulos CRUD</h2>
<ul>
    <li><a href="/admin/products.php">Gerir Produtos</a></li>
    <li><a href="/admin/categories.php">Gerir Categorias</a></li>
    <li><a href="/admin/stores.php">Gerir Lojas</a></li>
    <li><a href="/admin/customers.php">Gerir Clientes</a></li>
    <li><a href="/admin/orders.php">Gerir Encomendas</a></li>
    <li><a href="/admin/users.php">Gerir Utilizadores</a></li>
</ul>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
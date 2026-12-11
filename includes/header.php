<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$pageTitle = $pageTitle ?? 'Padaria & Pastelaria';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a href="/index.php" class="logo">Padaria &amp; Pastelaria</a>
            <nav class="main-nav">
                <a href="/index.php">Catálogo</a>
                <a href="/cart.php">Carrinho</a>
                <?php if (!empty($_SESSION['user_id'])): ?>
                    <a href="/admin/dashboard.php">Backoffice</a>
                    <a href="/admin/logout.php">Sair</a>
                <?php else: ?>
                    <a href="/admin/login.php">Área de Gestão</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main class="container">
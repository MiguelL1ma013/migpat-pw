<?php
require_once __DIR__ . '/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Catálogo — Padaria & Pastelaria';
$cartMessage = '';

// Garante que o carrinho existe na sessão antes de adicionar itens
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_to_cart') {
    $idProduct = (int) ($_POST['id_product'] ?? 0);
    $quantity = max(1, (int) ($_POST['quantity'] ?? 1));

    if ($idProduct > 0) {
        $stmt = $pdo->prepare("SELECT id_product FROM Products WHERE id_product = :id_product");
        $stmt->execute(['id_product' => $idProduct]);
        if ($stmt->fetch()) {
            // Acumula quantidades na sessão sem sair da página do catálogo
            $_SESSION['cart'][$idProduct] = ($_SESSION['cart'][$idProduct] ?? 0) + $quantity;
            $cartMessage = 'Produto adicionado ao carrinho.';
        }
    }
}

// Permite filtrar o catálogo público por categoria via ?category=ID
$selectedCategory = isset($_GET['category']) ? (int) $_GET['category'] : 0;

$categories = $pdo->query(
    "SELECT id_category, category FROM Categories ORDER BY category ASC"
)->fetchAll();

if ($selectedCategory > 0) {
    $stmt = $pdo->prepare(
        "SELECT
             Products.id_product,
             Products.product,
             Products.storage_type,
             Products.selling_price,
             Categories.category
         FROM Products
         INNER JOIN Categories ON Products.category_id = Categories.id_category
         WHERE Products.category_id = :category_id
         ORDER BY Products.product ASC"
    );
    $stmt->execute(['category_id' => $selectedCategory]);
    $products = $stmt->fetchAll();
} else {
    $products = $pdo->query(
        "SELECT
             Products.id_product,
             Products.product,
             Products.storage_type,
             Products.selling_price,
             Categories.category
         FROM Products
         INNER JOIN Categories ON Products.category_id = Categories.id_category
         ORDER BY Products.product ASC"
    )->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<h1>Catálogo de Produtos</h1>

<?php if ($cartMessage !== ''): ?>
    <p><strong><?= htmlspecialchars($cartMessage) ?></strong> <a href="/cart.php">Ver carrinho</a></p>
<?php endif; ?>

<p>
    <a href="/index.php">Todas as categorias</a>
    <?php foreach ($categories as $cat): ?>
        | <a href="/index.php?category=<?= (int) $cat['id_category'] ?>"><?= htmlspecialchars($cat['category']) ?></a>
    <?php endforeach; ?>
</p>

<hr>

<?php if (empty($products)): ?>
    <p>Não existem produtos disponíveis nesta categoria.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>Produto</th>
                <th>Categoria</th>
                <th>Conservação</th>
                <th>Preço</th>
                <th>Ação</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($products as $prod): ?>
                <tr>
                    <td><?= htmlspecialchars($prod['product']) ?></td>
                    <td><?= htmlspecialchars($prod['category']) ?></td>
                    <td><?= htmlspecialchars($prod['storage_type'] ?? '-') ?></td>
                    <td><?= number_format((float) $prod['selling_price'], 2, ',', '.') ?> €</td>
                    <td>
                        <!-- Submete para o próprio index.php para manter o utilizador no catálogo -->
                        <form method="post" action="/index.php" style="display:inline;">
                            <input type="hidden" name="action" value="add_to_cart">
                            <input type="hidden" name="id_product" value="<?= (int) $prod['id_product'] ?>">
                            <input type="number" name="quantity" value="1" min="1" style="width:60px;">
                            <button type="submit">Adicionar ao Carrinho</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
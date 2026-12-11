<?php
require_once __DIR__ . '/config/db.php';

$pageTitle = 'Catálogo — Padaria & Pastelaria';

$sql = "
    SELECT
        Products.id_product,
        Products.product,
        Products.storage_type,
        Products.selling_price,
        Categories.category,
        COALESCE(SUM(Store_Products.stock_available), 0) AS total_stock,
        GROUP_CONCAT(
            CONCAT(Stores.store_name, ' (', Store_Products.stock_available, ')')
            ORDER BY Stores.store_name ASC
            SEPARATOR ', '
        ) AS stores_info
    FROM Products
    INNER JOIN Categories
        ON Products.category_id = Categories.id_category
    LEFT JOIN Store_Products
        ON Products.id_product = Store_Products.id_product
    LEFT JOIN Stores
        ON Store_Products.id_store = Stores.id_store
    GROUP BY
        Products.id_product,
        Products.product,
        Products.storage_type,
        Products.selling_price,
        Categories.category
    ORDER BY Products.id_product ASC
";

$stmt = $pdo->query($sql);
$items = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<h1>Catálogo de Produtos</h1>

<?php if (empty($items)): ?>
    <p>Ainda não existem produtos registados na base de dados.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>Produto</th>
                <th>Categoria</th>
                <th>Conservação</th>
                <th>Disponibilidade por Loja</th>
                <th>Stock Total</th>
                <th>Preço</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['product']) ?></td>
                    <td><?= htmlspecialchars($item['category']) ?></td>
                    <td><?= htmlspecialchars($item['storage_type'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($item['stores_info'] ?? 'Sem loja') ?></td>
                    <td><?= (int) $item['total_stock'] ?></td>
                    <td><?= number_format((float) ($item['selling_price'] ?? 0), 2, ',', '.') ?> €</td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
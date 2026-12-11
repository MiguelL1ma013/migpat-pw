<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Itens de Encomenda — Backoffice';
$message = '';
$error = '';

// Preserva a encomenda ativa entre pedidos GET e POST para manter o contexto da lista
$selectedOrderFilter = trim($_GET['id_order'] ?? ($_POST['id_order'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica qual operação do formulário (criar, editar ou eliminar) foi submetida
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $idOrder = trim($_POST['id_order'] ?? '');
        $idProduct = (int) ($_POST['id_product'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 0);

        if ($idOrder === '' || $idProduct <= 0 || $quantity <= 0) {
            $error = 'Seleciona uma encomenda, um produto e uma quantidade maior que zero.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO Order_Products (id_order, id_product, quantity)
                     VALUES (:id_order, :id_product, :quantity)"
                );
                $stmt->execute([
                    'id_order' => $idOrder,
                    'id_product' => $idProduct,
                    'quantity' => $quantity,
                ]);
                $message = 'Item adicionado à encomenda com sucesso.';
            } catch (PDOException $e) {
                // Bloqueia duplicação do mesmo produto na mesma encomenda (chave única uq_order_product)
                $error = 'Não foi possível adicionar o item (este produto já consta na encomenda).';
            }
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['id_order_product'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 0);

        if ($id <= 0 || $quantity <= 0) {
            $error = 'Indica uma quantidade válida maior que zero.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE Order_Products
                     SET quantity = :quantity
                     WHERE id_order_product = :id_order_product"
                );
                $stmt->execute([
                    'quantity' => $quantity,
                    'id_order_product' => $id,
                ]);
                $message = 'Quantidade atualizada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar o item da encomenda.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id_order_product'] ?? 0);
        if ($id <= 0) {
            $error = 'Item inválido para eliminar.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM Order_Products WHERE id_order_product = :id_order_product");
                $stmt->execute(['id_order_product' => $id]);
                $message = 'Item removido da encomenda com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível remover o item da encomenda.';
            }
        }
    }
}

$orders = $pdo->query("SELECT id_order FROM Orders ORDER BY date DESC")->fetchAll();
$products = $pdo->query("SELECT id_product, product FROM Products ORDER BY product ASC")->fetchAll();

// Carrega o registo indicado em ?edit=ID para preencher o formulário de edição
$editItem = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $pdo->prepare(
            "SELECT id_order_product, id_order, id_product, quantity
             FROM Order_Products
             WHERE id_order_product = :id_order_product"
        );
        $stmt->execute(['id_order_product' => $editId]);
        $editItem = $stmt->fetch();
        if ($editItem && $selectedOrderFilter === '') {
            $selectedOrderFilter = $editItem['id_order'];
        }
    }
}

// Filtra pela encomenda selecionada quando existe id_order ativo
if ($selectedOrderFilter !== '') {
    $stmtItems = $pdo->prepare(
        "SELECT
             Order_Products.id_order_product,
             Order_Products.id_order,
             Order_Products.id_product,
             Order_Products.quantity,
             Products.product,
             Products.selling_price
         FROM Order_Products
         INNER JOIN Products ON Order_Products.id_product = Products.id_product
         WHERE Order_Products.id_order = :id_order
         ORDER BY Order_Products.id_order_product ASC"
    );
    $stmtItems->execute(['id_order' => $selectedOrderFilter]);
    $items = $stmtItems->fetchAll();
} else {
    $items = $pdo->query(
        "SELECT
             Order_Products.id_order_product,
             Order_Products.id_order,
             Order_Products.id_product,
             Order_Products.quantity,
             Products.product,
             Products.selling_price
         FROM Order_Products
         INNER JOIN Products ON Order_Products.id_product = Products.id_product
         ORDER BY Order_Products.id_order DESC, Order_Products.id_order_product ASC"
    )->fetchAll();
}

$filterQuery = $selectedOrderFilter !== '' ? '?id_order=' . urlencode($selectedOrderFilter) : '';

require_once __DIR__ . '/../includes/header.php';
?>

<h1>
    Gerir Itens de Encomenda
    <?= $selectedOrderFilter !== '' ? ' — ' . htmlspecialchars($selectedOrderFilter) : '' ?>
</h1>
<p>
    <a href="/admin/orders.php">&larr; Voltar às Encomendas</a>
    <?php if ($selectedOrderFilter !== ''): ?>
        | <a href="/admin/order_products.php">Ver Todas as Encomendas</a>
    <?php endif; ?>
</p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editItem ? 'Editar Quantidade' : 'Adicionar Produto à Encomenda' ?></h2>
<form method="post" action="/admin/order_products.php<?= $filterQuery ?>">
    <!-- Alterna o mesmo formulário entre inserir novo item e alterar quantidade -->
    <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
    <?php if ($editItem): ?>
        <input type="hidden" name="id_order_product" value="<?= (int) $editItem['id_order_product'] ?>">
    <?php endif; ?>

    <div>
        <label for="id_order">Encomenda</label><br>
        <!-- Bloqueia a troca de encomenda na edição para respeitar a restrição única -->
        <select id="id_order" name="id_order" <?= $editItem ? 'disabled' : 'required' ?>>
            <option value="">-- Seleciona --</option>
            <?php $activeOrder = $editItem['id_order'] ?? $selectedOrderFilter; ?>
            <?php foreach ($orders as $ord): ?>
                <option value="<?= htmlspecialchars($ord['id_order']) ?>" <?= $activeOrder === $ord['id_order'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($ord['id_order']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <br>

    <div>
        <label for="id_product">Produto</label><br>
        <select id="id_product" name="id_product" <?= $editItem ? 'disabled' : 'required' ?>>
            <option value="">-- Seleciona --</option>
            <?php foreach ($products as $prod): ?>
                <?php $selectedProd = (int) ($editItem['id_product'] ?? 0); ?>
                <option value="<?= (int) $prod['id_product'] ?>" <?= $selectedProd === (int) $prod['id_product'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($prod['product']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <br>

    <div>
        <label for="quantity">Quantidade</label><br>
        <input
            type="number"
            min="1"
            id="quantity"
            name="quantity"
            value="<?= htmlspecialchars((string) ($editItem['quantity'] ?? '1')) ?>"
            required
        >
    </div>
    <br>

    <button type="submit"><?= $editItem ? 'Guardar Alterações' : 'Adicionar' ?></button>
    <?php if ($editItem): ?>
        <a href="/admin/order_products.php<?= $filterQuery ?>">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Itens Registados</h2>
<?php if (empty($items)): ?>
    <p>Ainda não existem itens associados a esta seleção.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>Encomenda</th>
                <th>Produto</th>
                <th>Quantidade</th>
                <th>Subtotal Estimado</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $row): ?>
                <?php $subtotal = (int) $row['quantity'] * (float) ($row['selling_price'] ?? 0); ?>
                <tr>
                    <td><?= htmlspecialchars($row['id_order']) ?></td>
                    <td><?= htmlspecialchars($row['product']) ?></td>
                    <td><?= (int) $row['quantity'] ?></td>
                    <td><?= number_format($subtotal, 2, ',', '.') ?> €</td>
                    <td>
                        <?php $editUrl = '/admin/order_products.php?edit=' . (int) $row['id_order_product'] . ($selectedOrderFilter !== '' ? '&id_order=' . urlencode($selectedOrderFilter) : ''); ?>
                        <a href="<?= $editUrl ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/order_products.php<?= $filterQuery ?>"
                            style="display:inline;"
                            onsubmit="return confirm('Remover este item da encomenda?');"
                        >
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_order_product" value="<?= (int) $row['id_order_product'] ?>">
                            <button type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
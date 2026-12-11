<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Produtos — Backoffice';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica qual ação do formulário (criar, editar ou eliminar) foi submetida
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $productName = trim($_POST['product'] ?? '');
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $storageType = trim($_POST['storage_type'] ?? '');
        $sellingPriceRaw = str_replace(',', '.', trim($_POST['selling_price'] ?? '0'));
        $sellingPrice = is_numeric($sellingPriceRaw) ? (float) $sellingPriceRaw : -1;

        if ($productName === '' || $categoryId <= 0 || $sellingPrice < 0) {
            $error = 'Preenche o nome, a categoria e um preço válido.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO Products (product, category_id, storage_type, selling_price)
                     VALUES (:product, :category_id, :storage_type, :selling_price)"
                );
                $stmt->execute([
                    'product' => $productName,
                    'category_id' => $categoryId,
                    // Guarda NULL quando o campo de conservação fica vazio
                    'storage_type' => $storageType !== '' ? $storageType : null,
                    'selling_price' => $sellingPrice,
                ]);
                $message = 'Produto criado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível criar o produto (verifica se o nome já existe).';
            }
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['id_product'] ?? 0);
        $productName = trim($_POST['product'] ?? '');
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $storageType = trim($_POST['storage_type'] ?? '');
        $sellingPriceRaw = str_replace(',', '.', trim($_POST['selling_price'] ?? '0'));
        $sellingPrice = is_numeric($sellingPriceRaw) ? (float) $sellingPriceRaw : -1;

        if ($id <= 0 || $productName === '' || $categoryId <= 0 || $sellingPrice < 0) {
            $error = 'Dados inválidos para atualizar o produto.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE Products
                     SET product = :product,
                         category_id = :category_id,
                         storage_type = :storage_type,
                         selling_price = :selling_price
                     WHERE id_product = :id_product"
                );
                $stmt->execute([
                    'product' => $productName,
                    'category_id' => $categoryId,
                    'storage_type' => $storageType !== '' ? $storageType : null,
                    'selling_price' => $sellingPrice,
                    'id_product' => $id,
                ]);
                $message = 'Produto atualizado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar o produto.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id_product'] ?? 0);
        if ($id <= 0) {
            $error = 'Produto inválido para eliminar.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM Products WHERE id_product = :id_product");
                $stmt->execute(['id_product' => $id]);
                $message = 'Produto eliminado com sucesso.';
            } catch (PDOException $e) {
                // Bloqueia remoção se houver restrição de chave estrangeira em Order_Products (ON DELETE RESTRICT)
                $error = 'Não foi possível eliminar o produto (pode estar associado a encomendas).';
            }
        }
    }
}

$categories = $pdo->query(
    "SELECT id_category, category FROM Categories ORDER BY category ASC"
)->fetchAll();

// Carrega o produto selecionado via ?edit=ID para preencher o formulário de edição
$editProduct = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $pdo->prepare(
            "SELECT id_product, product, category_id, storage_type, selling_price
             FROM Products
             WHERE id_product = :id_product"
        );
        $stmt->execute(['id_product' => $editId]);
        $editProduct = $stmt->fetch();
    }
}

$products = $pdo->query(
    "SELECT
         Products.id_product,
         Products.product,
         Products.category_id,
         Products.storage_type,
         Products.selling_price,
         Categories.category
     FROM Products
     INNER JOIN Categories
         ON Products.category_id = Categories.id_category
     ORDER BY Products.id_product ASC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Gerir Produtos</h1>
<p><a href="/admin/dashboard.php">&larr; Voltar ao Dashboard</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editProduct ? 'Editar Produto' : 'Novo Produto' ?></h2>
<form method="post" action="/admin/products.php">
    <!-- Alterna o mesmo formulário entre modo criar e modo editar -->
    <input type="hidden" name="action" value="<?= $editProduct ? 'update' : 'create' ?>">
    <?php if ($editProduct): ?>
        <input type="hidden" name="id_product" value="<?= (int) $editProduct['id_product'] ?>">
    <?php endif; ?>

    <div>
        <label for="product">Nome do Produto</label><br>
        <input
            type="text"
            id="product"
            name="product"
            value="<?= htmlspecialchars($editProduct['product'] ?? '') ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="category_id">Categoria</label><br>
        <select id="category_id" name="category_id" required>
            <option value="">-- Seleciona --</option>
            <?php foreach ($categories as $cat): ?>
                <?php $selectedCat = (int) ($editProduct['category_id'] ?? 0); ?>
                <option
                    value="<?= (int) $cat['id_category'] ?>"
                    <?= $selectedCat === (int) $cat['id_category'] ? 'selected' : '' ?>
                >
                    <?= htmlspecialchars($cat['category']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <br>

    <div>
        <label for="storage_type">Conservação / Armazenamento</label><br>
        <input
            type="text"
            id="storage_type"
            name="storage_type"
            value="<?= htmlspecialchars($editProduct['storage_type'] ?? '') ?>"
            placeholder="Ex.: Ambiente, Refrigeração"
        >
    </div>
    <br>

    <div>
        <label for="selling_price">Preço de Venda (€)</label><br>
        <input
            type="number"
            step="0.01"
            min="0"
            id="selling_price"
            name="selling_price"
            value="<?= htmlspecialchars((string) ($editProduct['selling_price'] ?? '')) ?>"
            required
        >
    </div>
    <br>

    <button type="submit"><?= $editProduct ? 'Guardar Alterações' : 'Criar' ?></button>
    <?php if ($editProduct): ?>
        <a href="/admin/products.php">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Produtos Existentes</h2>
<?php if (empty($products)): ?>
    <p>Ainda não existem produtos registados.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>ID</th>
                <th>Produto</th>
                <th>Categoria</th>
                <th>Conservação</th>
                <th>Preço</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($products as $prod): ?>
                <tr>
                    <td><?= (int) $prod['id_product'] ?></td>
                    <td><?= htmlspecialchars($prod['product']) ?></td>
                    <td><?= htmlspecialchars($prod['category']) ?></td>
                    <td><?= htmlspecialchars($prod['storage_type'] ?? '-') ?></td>
                    <td><?= number_format((float) $prod['selling_price'], 2, ',', '.') ?> €</td>
                    <td>
                        <a href="/admin/products.php?edit=<?= (int) $prod['id_product'] ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/products.php"
                            style="display:inline;"
                            onsubmit="return confirm('Eliminar este produto?');"
                        >
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_product" value="<?= (int) $prod['id_product'] ?>">
                            <button type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
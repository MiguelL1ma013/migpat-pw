<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Stock por Loja — Backoffice';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica a operação submetida (criar, editar ou eliminar)
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $idStore = (int) ($_POST['id_store'] ?? 0);
        $idProduct = (int) ($_POST['id_product'] ?? 0);
        $unitsSold = max(0, (int) ($_POST['units_sold'] ?? 0));
        $unsoldUnits = max(0, (int) ($_POST['unsold_units'] ?? 0));
        $stockAvailable = max(0, (int) ($_POST['stock_available'] ?? 0));
        $profitRaw = str_replace(',', '.', trim($_POST['profit'] ?? '0'));
        $profit = is_numeric($profitRaw) ? (float) $profitRaw : 0.0;

        if ($idStore <= 0 || $idProduct <= 0) {
            $error = 'Seleciona uma loja e um produto válidos.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO Store_Products (id_store, id_product, units_sold, unsold_units, stock_available, profit)
                     VALUES (:id_store, :id_product, :units_sold, :unsold_units, :stock_available, :profit)"
                );
                $stmt->execute([
                    'id_store' => $idStore,
                    'id_product' => $idProduct,
                    'units_sold' => $unitsSold,
                    'unsold_units' => $unsoldUnits,
                    'stock_available' => $stockAvailable,
                    'profit' => $profit,
                ]);
                $message = 'Registo de stock criado com sucesso.';
            } catch (PDOException $e) {
                // Bloqueia duplicação da mesma dupla loja + produto (UNIQUE uq_store_product)
                $error = 'Não foi possível criar o registo (já existe stock para este produto nesta loja).';
            }
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['id_store_products'] ?? 0);
        $unitsSold = max(0, (int) ($_POST['units_sold'] ?? 0));
        $unsoldUnits = max(0, (int) ($_POST['unsold_units'] ?? 0));
        $stockAvailable = max(0, (int) ($_POST['stock_available'] ?? 0));
        $profitRaw = str_replace(',', '.', trim($_POST['profit'] ?? '0'));
        $profit = is_numeric($profitRaw) ? (float) $profitRaw : 0.0;

        if ($id <= 0) {
            $error = 'Registo de stock inválido.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE Store_Products
                     SET units_sold = :units_sold,
                         unsold_units = :unsold_units,
                         stock_available = :stock_available,
                         profit = :profit
                     WHERE id_store_products = :id_store_products"
                );
                $stmt->execute([
                    'units_sold' => $unitsSold,
                    'unsold_units' => $unsoldUnits,
                    'stock_available' => $stockAvailable,
                    'profit' => $profit,
                    'id_store_products' => $id,
                ]);
                $message = 'Registo de stock atualizado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar o registo de stock.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id_store_products'] ?? 0);
        if ($id <= 0) {
            $error = 'Registo inválido para eliminar.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM Store_Products WHERE id_store_products = :id_store_products");
                $stmt->execute(['id_store_products' => $id]);
                $message = 'Registo de stock eliminado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível eliminar o registo de stock.';
            }
        }
    }
}

$stores = $pdo->query("SELECT id_store, store_name FROM Stores ORDER BY store_name ASC")->fetchAll();
$products = $pdo->query("SELECT id_product, product FROM Products ORDER BY product ASC")->fetchAll();

$editRow = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $pdo->prepare(
            "SELECT id_store_products, id_store, id_product, units_sold, unsold_units, stock_available, profit
             FROM Store_Products
             WHERE id_store_products = :id_store_products"
        );
        $stmt->execute(['id_store_products' => $editId]);
        $editRow = $stmt->fetch();
    }
}

$rows = $pdo->query(
    "SELECT
         Store_Products.id_store_products,
         Store_Products.id_store,
         Store_Products.id_product,
         Store_Products.units_sold,
         Store_Products.unsold_units,
         Store_Products.stock_available,
         Store_Products.profit,
         Stores.store_name,
         Products.product
     FROM Store_Products
     INNER JOIN Stores ON Store_Products.id_store = Stores.id_store
     INNER JOIN Products ON Store_Products.id_product = Products.id_product
     ORDER BY Stores.store_name ASC, Products.product ASC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Gerir Stock por Loja</h1>
<p><a href="/admin/dashboard.php">&larr; Voltar ao Dashboard</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editRow ? 'Editar Stock' : 'Novo Registo de Stock' ?></h2>
<form method="post" action="/admin/stock.php">
    <!-- Alterna o mesmo formulário entre criar e editar -->
    <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
    <?php if ($editRow): ?>
        <input type="hidden" name="id_store_products" value="<?= (int) $editRow['id_store_products'] ?>">
    <?php endif; ?>

    <div>
        <label for="id_store">Loja</label><br>
        <select id="id_store" name="id_store" <?= $editRow ? 'disabled' : 'required' ?>>
            <option value="">-- Seleciona --</option>
            <?php foreach ($stores as $st): ?>
                <?php $selectedStore = (int) ($editRow['id_store'] ?? 0); ?>
                <option value="<?= (int) $st['id_store'] ?>" <?= $selectedStore === (int) $st['id_store'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($st['store_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <br>

    <div>
        <label for="id_product">Produto</label><br>
        <select id="id_product" name="id_product" <?= $editRow ? 'disabled' : 'required' ?>>
            <option value="">-- Seleciona --</option>
            <?php foreach ($products as $pr): ?>
                <?php $selectedProd = (int) ($editRow['id_product'] ?? 0); ?>
                <option value="<?= (int) $pr['id_product'] ?>" <?= $selectedProd === (int) $pr['id_product'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($pr['product']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <br>

    <div>
        <label for="stock_available">Stock Disponível</label><br>
        <input
            type="number"
            min="0"
            id="stock_available"
            name="stock_available"
            value="<?= htmlspecialchars((string) ($editRow['stock_available'] ?? '0')) ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="units_sold">Unidades Vendidas</label><br>
        <input
            type="number"
            min="0"
            id="units_sold"
            name="units_sold"
            value="<?= htmlspecialchars((string) ($editRow['units_sold'] ?? '0')) ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="unsold_units">Unidades Não Vendidas</label><br>
        <input
            type="number"
            min="0"
            id="unsold_units"
            name="unsold_units"
            value="<?= htmlspecialchars((string) ($editRow['unsold_units'] ?? '0')) ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="profit">Lucro (€)</label><br>
        <input
            type="number"
            step="0.01"
            id="profit"
            name="profit"
            value="<?= htmlspecialchars((string) ($editRow['profit'] ?? '0')) ?>"
            required
        >
    </div>
    <br>

    <button type="submit"><?= $editRow ? 'Guardar Alterações' : 'Criar' ?></button>
    <?php if ($editRow): ?>
        <a href="/admin/stock.php">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Stock Registado</h2>
<?php if (empty($rows)): ?>
    <p>Ainda não existem registos de stock por loja.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>Loja</th>
                <th>Produto</th>
                <th>Stock</th>
                <th>Vendidas</th>
                <th>Não Vendidas</th>
                <th>Lucro</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= htmlspecialchars($r['store_name']) ?></td>
                    <td><?= htmlspecialchars($r['product']) ?></td>
                    <td><?= (int) $r['stock_available'] ?></td>
                    <td><?= (int) $r['units_sold'] ?></td>
                    <td><?= (int) $r['unsold_units'] ?></td>
                    <td><?= number_format((float) $r['profit'], 2, ',', '.') ?> €</td>
                    <td>
                        <a href="/admin/stock.php?edit=<?= (int) $r['id_store_products'] ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/stock.php"
                            style="display:inline;"
                            onsubmit="return confirm('Eliminar este registo de stock?');"
                        >
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_store_products" value="<?= (int) $r['id_store_products'] ?>">
                            <button type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
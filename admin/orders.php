<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Encomendas — Backoffice';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica a operação submetida no formulário (criar, editar ou eliminar)
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $idOrder = trim($_POST['id_order'] ?? '');
        $idCostumer = trim($_POST['id_costumer'] ?? '');
        $dateRaw = trim($_POST['date'] ?? '');
        // Converte input datetime-local (YYYY-MM-DDTHH:MM) para formato DATETIME do MySQL
        $dateFormatted = $dateRaw !== '' ? str_replace('T', ' ', $dateRaw) . (strlen($dateRaw) === 16 ? ':00' : '') : '';
        $totalRaw = str_replace(',', '.', trim($_POST['total_bill'] ?? '0'));
        $totalBill = is_numeric($totalRaw) ? (float) $totalRaw : -1;
        $paymentMethod = trim($_POST['payment_method'] ?? '');
        $promotionApplied = isset($_POST['promotion_applied']) ? 1 : 0;

        if ($idOrder === '' || $idCostumer === '' || $dateFormatted === '' || $totalBill < 0) {
            $error = 'Preenche o ID da encomenda, o cliente, a data e um total válido.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO Orders (id_order, id_costumer, date, total_bill, payment_method, promotion_applied)
                     VALUES (:id_order, :id_costumer, :date, :total_bill, :payment_method, :promotion_applied)"
                );
                $stmt->execute([
                    'id_order' => $idOrder,
                    'id_costumer' => $idCostumer,
                    'date' => $dateFormatted,
                    'total_bill' => $totalBill,
                    'payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
                    'promotion_applied' => $promotionApplied,
                ]);
                $message = 'Encomenda criada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível criar a encomenda (verifica se o ID já existe e se o cliente existe).';
            }
        }
    } elseif ($action === 'update') {
        $idOrder = trim($_POST['id_order'] ?? '');
        $idCostumer = trim($_POST['id_costumer'] ?? '');
        $dateRaw = trim($_POST['date'] ?? '');
        $dateFormatted = $dateRaw !== '' ? str_replace('T', ' ', $dateRaw) . (strlen($dateRaw) === 16 ? ':00' : '') : '';
        $totalRaw = str_replace(',', '.', trim($_POST['total_bill'] ?? '0'));
        $totalBill = is_numeric($totalRaw) ? (float) $totalRaw : -1;
        $paymentMethod = trim($_POST['payment_method'] ?? '');
        $promotionApplied = isset($_POST['promotion_applied']) ? 1 : 0;

        if ($idOrder === '' || $idCostumer === '' || $dateFormatted === '' || $totalBill < 0) {
            $error = 'Dados inválidos para atualizar a encomenda.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE Orders
                     SET id_costumer = :id_costumer,
                         date = :date,
                         total_bill = :total_bill,
                         payment_method = :payment_method,
                         promotion_applied = :promotion_applied
                     WHERE id_order = :id_order"
                );
                $stmt->execute([
                    'id_costumer' => $idCostumer,
                    'date' => $dateFormatted,
                    'total_bill' => $totalBill,
                    'payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
                    'promotion_applied' => $promotionApplied,
                    'id_order' => $idOrder,
                ]);
                $message = 'Encomenda atualizada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar a encomenda.';
            }
        }
    } elseif ($action === 'delete') {
        $idOrder = trim($_POST['id_order'] ?? '');
        if ($idOrder === '') {
            $error = 'Encomenda inválida para eliminar.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM Orders WHERE id_order = :id_order");
                $stmt->execute(['id_order' => $idOrder]);
                $message = 'Encomenda eliminada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível eliminar a encomenda.';
            }
        }
    }
}

$customers = $pdo->query("SELECT id_costumer FROM Customers ORDER BY id_costumer ASC")->fetchAll();

// Carrega a encomenda indicada em ?edit=ID para preencher o formulário de edição
$editOrder = null;
if (isset($_GET['edit'])) {
    $editId = trim($_GET['edit']);
    if ($editId !== '') {
        $stmt = $pdo->prepare(
            "SELECT id_order, id_costumer, date, total_bill, payment_method, promotion_applied
             FROM Orders
             WHERE id_order = :id_order"
        );
        $stmt->execute(['id_order' => $editId]);
        $editOrder = $stmt->fetch();
    }
}

$orders = $pdo->query(
    "SELECT id_order, id_costumer, date, total_bill, payment_method, promotion_applied
     FROM Orders
     ORDER BY date DESC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Gerir Encomendas</h1>
<p><a href="/admin/dashboard.php">&larr; Voltar ao Dashboard</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editOrder ? 'Editar Encomenda' : 'Nova Encomenda' ?></h2>
<form method="post" action="/admin/orders.php">
    <!-- Alterna o mesmo formulário entre modo criar e modo editar -->
    <input type="hidden" name="action" value="<?= $editOrder ? 'update' : 'create' ?>">

    <div>
        <label for="id_order">ID da Encomenda</label><br>
        <input
            type="text"
            id="id_order"
            name="id_order"
            maxlength="10"
            value="<?= htmlspecialchars($editOrder['id_order'] ?? '') ?>"
            <?= $editOrder ? 'readonly' : 'required' ?>
        >
    </div>
    <br>

    <div>
        <label for="id_costumer">Cliente</label><br>
        <select id="id_costumer" name="id_costumer" required>
            <option value="">-- Seleciona --</option>
            <?php foreach ($customers as $c): ?>
                <?php $selectedCust = $editOrder['id_costumer'] ?? ''; ?>
                <option value="<?= htmlspecialchars($c['id_costumer']) ?>" <?= $selectedCust === $c['id_costumer'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['id_costumer']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <br>

    <div>
        <label for="date">Data e Hora</label><br>
        <?php
        $dateInputValue = '';
        if (!empty($editOrder['date'])) {
            $dateInputValue = date('Y-m-d\TH:i', strtotime($editOrder['date']));
        }
        ?>
        <input
            type="datetime-local"
            id="date"
            name="date"
            value="<?= htmlspecialchars($dateInputValue) ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="total_bill">Total (€)</label><br>
        <input
            type="number"
            step="0.01"
            min="0"
            id="total_bill"
            name="total_bill"
            value="<?= htmlspecialchars((string) ($editOrder['total_bill'] ?? '')) ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="payment_method">Método de Pagamento</label><br>
        <input
            type="text"
            id="payment_method"
            name="payment_method"
            maxlength="20"
            value="<?= htmlspecialchars($editOrder['payment_method'] ?? '') ?>"
            placeholder="Ex.: Cash, Card, MBWay"
        >
    </div>
    <br>

    <div>
        <label>
            <input
                type="checkbox"
                name="promotion_applied"
                value="1"
                <?= !empty($editOrder['promotion_applied']) ? 'checked' : '' ?>
            >
            Promoção Aplicada
        </label>
    </div>
    <br>

    <button type="submit"><?= $editOrder ? 'Guardar Alterações' : 'Criar' ?></button>
    <?php if ($editOrder): ?>
        <a href="/admin/orders.php">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Encomendas Existentes</h2>
<?php if (empty($orders)): ?>
    <p>Ainda não existem encomendas registadas.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>ID</th>
                <th>Cliente</th>
                <th>Data</th>
                <th>Total</th>
                <th>Pagamento</th>
                <th>Promoção</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($orders as $order): ?>
                <tr>
                    <td><?= htmlspecialchars($order['id_order']) ?></td>
                    <td><?= htmlspecialchars($order['id_costumer']) ?></td>
                    <td><?= htmlspecialchars($order['date']) ?></td>
                    <td><?= number_format((float) $order['total_bill'], 2, ',', '.') ?> €</td>
                    <td><?= htmlspecialchars($order['payment_method'] ?? '-') ?></td>
                    <td><?= !empty($order['promotion_applied']) ? 'Sim' : 'Não' ?></td>
                    <td>
                        <!-- Abre os produtos desta encomenda já filtrados e pré-selecionados -->
                        <a href="/admin/order_products.php?id_order=<?= urlencode($order['id_order']) ?>">Produtos</a>
                        |
                        <a href="/admin/orders.php?edit=<?= urlencode($order['id_order']) ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/orders.php"
                            style="display:inline;"
                            onsubmit="return confirm('Eliminar esta encomenda?');"
                        >
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_order" value="<?= htmlspecialchars($order['id_order']) ?>">
                            <button type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
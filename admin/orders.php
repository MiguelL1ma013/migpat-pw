<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Encomendas — Backoffice';
$message = '';
$error = '';

$allowedPaymentMethods = ['Cash', 'Card', 'MBWay'];

/**
 * Calcula o próximo ID sequencial no formato ORD06575 com base no maior código ORD existente.
 */
function getNextOrderId(PDO $pdo): string
{
    // Extrai a parte numérica após 'ORD' para obter o maior número atual na BD
    $maxNum = (int) $pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(id_order, 4) AS UNSIGNED)), 0)
         FROM Orders
         WHERE id_order REGEXP '^ORD[0-9]+$'"
    )->fetchColumn();

    $nextNum = $maxNum + 1;
    // Mantém 5 dígitos (ex.: 06575); se passar de 99999 acompanha o número
    $numPart = $nextNum <= 99999
        ? str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT)
        : (string) $nextNum;

    return 'ORD' . $numPart;
}

/**
 * Devolve o id_costumer correspondente ao nome indicado (em costumer_segment), criando se não existir.
 */
function resolveCustomerIdByName(PDO $pdo, string $customerName): string
{
    $stmt = $pdo->prepare(
        "SELECT id_costumer
         FROM Customers
         WHERE LOWER(costumer_segment) = LOWER(:name)
         LIMIT 1"
    );
    $stmt->execute(['name' => $customerName]);
    $existingId = $stmt->fetchColumn();

    if ($existingId) {
        return (string) $existingId;
    }

    // Gera um ID de cliente automático único caso o nome ainda não exista na tabela Customers
    $checkStmt = $pdo->prepare("SELECT 1 FROM Customers WHERE id_costumer = :id LIMIT 1");
    do {
        $newCustomerId = 'CUS' . str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $checkStmt->execute(['id' => $newCustomerId]);
    } while ($checkStmt->fetchColumn());

    $insertStmt = $pdo->prepare(
        "INSERT INTO Customers (id_costumer, costumer_age, costumer_gender, costumer_segment, loyalty_member)
         VALUES (:id_costumer, NULL, NULL, :costumer_segment, 0)"
    );
    $insertStmt->execute([
        'id_costumer' => $newCustomerId,
        'costumer_segment' => substr($customerName, 0, 30),
    ]);

    return $newCustomerId;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica a operação submetida no formulário (criar, editar ou eliminar)
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $customerName = trim($_POST['customer_name'] ?? '');
        $dateRaw = trim($_POST['date'] ?? '');
        // Converte input datetime-local (YYYY-MM-DDTHH:MM) para formato DATETIME do MySQL
        $dateFormatted = $dateRaw !== '' ? str_replace('T', ' ', $dateRaw) . (strlen($dateRaw) === 16 ? ':00' : '') : '';
        $totalRaw = str_replace(',', '.', trim($_POST['total_bill'] ?? '0'));
        $totalBill = is_numeric($totalRaw) ? (float) $totalRaw : -1;
        $paymentMethod = trim($_POST['payment_method'] ?? '');
        $promotionApplied = isset($_POST['promotion_applied']) ? 1 : 0;

        if ($customerName === '' || $dateFormatted === '' || $totalBill < 0 || !in_array($paymentMethod, $allowedPaymentMethods, true)) {
            $error = 'Preenche o nome do cliente, a data, um total válido e o método de pagamento.';
        } else {
            try {
                $pdo->beginTransaction();
                $idCostumer = resolveCustomerIdByName($pdo, $customerName);
                $idOrder = getNextOrderId($pdo);

                $stmt = $pdo->prepare(
                    "INSERT INTO Orders (id_order, id_costumer, date, total_bill, payment_method, promotion_applied)
                     VALUES (:id_order, :id_costumer, :date, :total_bill, :payment_method, :promotion_applied)"
                );
                $stmt->execute([
                    'id_order' => $idOrder,
                    'id_costumer' => $idCostumer,
                    'date' => $dateFormatted,
                    'total_bill' => $totalBill,
                    'payment_method' => $paymentMethod,
                    'promotion_applied' => $promotionApplied,
                ]);
                $pdo->commit();
                $message = 'Encomenda ' . $idOrder . ' criada com sucesso.';
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Não foi possível criar a encomenda.';
            }
        }
    } elseif ($action === 'update') {
        $idOrder = trim($_POST['id_order'] ?? '');
        $customerName = trim($_POST['customer_name'] ?? '');
        $dateRaw = trim($_POST['date'] ?? '');
        $dateFormatted = $dateRaw !== '' ? str_replace('T', ' ', $dateRaw) . (strlen($dateRaw) === 16 ? ':00' : '') : '';
        $totalRaw = str_replace(',', '.', trim($_POST['total_bill'] ?? '0'));
        $totalBill = is_numeric($totalRaw) ? (float) $totalRaw : -1;
        $paymentMethod = trim($_POST['payment_method'] ?? '');
        $promotionApplied = isset($_POST['promotion_applied']) ? 1 : 0;

        if ($idOrder === '' || $customerName === '' || $dateFormatted === '' || $totalBill < 0 || !in_array($paymentMethod, $allowedPaymentMethods, true)) {
            $error = 'Dados inválidos para atualizar a encomenda.';
        } else {
            try {
                $pdo->beginTransaction();
                $idCostumer = resolveCustomerIdByName($pdo, $customerName);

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
                    'payment_method' => $paymentMethod,
                    'promotion_applied' => $promotionApplied,
                    'id_order' => $idOrder,
                ]);
                $pdo->commit();
                $message = 'Encomenda ' . $idOrder . ' atualizada com sucesso.';
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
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

// Carrega a encomenda indicada em ?edit=ID para preencher o formulário de edição
$editOrder = null;
if (isset($_GET['edit'])) {
    $editId = trim($_GET['edit']);
    if ($editId !== '') {
        $stmt = $pdo->prepare(
            "SELECT
                 Orders.id_order,
                 Orders.id_costumer,
                 Orders.date,
                 Orders.total_bill,
                 Orders.payment_method,
                 Orders.promotion_applied,
                 Customers.costumer_segment
             FROM Orders
             LEFT JOIN Customers ON Orders.id_costumer = Customers.id_costumer
             WHERE Orders.id_order = :id_order"
        );
        $stmt->execute(['id_order' => $editId]);
        $editOrder = $stmt->fetch();
    }
}

// Ordena do maior ID numérico após 'ORD' para o menor (e usa id_order como desempate)
$orders = $pdo->query(
    "SELECT
         Orders.id_order,
         Orders.id_costumer,
         Orders.date,
         Orders.total_bill,
         Orders.payment_method,
         Orders.promotion_applied,
         Customers.costumer_segment
     FROM Orders
     INNER JOIN Customers ON Orders.id_costumer = Customers.id_costumer
     ORDER BY CAST(SUBSTRING(Orders.id_order, 4) AS UNSIGNED) DESC, Orders.id_order DESC"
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

<h2><?= $editOrder ? 'Editar Encomenda (' . htmlspecialchars($editOrder['id_order']) . ')' : 'Nova Encomenda' ?></h2>
<form method="post" action="/admin/orders.php">
    <!-- Alterna o mesmo formulário entre criar e editar; o ID ORD... é gerado automaticamente -->
    <input type="hidden" name="action" value="<?= $editOrder ? 'update' : 'create' ?>">
    <?php if ($editOrder): ?>
        <input type="hidden" name="id_order" value="<?= htmlspecialchars($editOrder['id_order']) ?>">
    <?php endif; ?>

    <div>
        <label for="customer_name">Nome do Cliente</label><br>
        <?php $editCustomerName = ($editOrder['costumer_segment'] ?? '') !== '' ? $editOrder['costumer_segment'] : ($editOrder['id_costumer'] ?? ''); ?>
        <input
            type="text"
            id="customer_name"
            name="customer_name"
            maxlength="30"
            value="<?= htmlspecialchars($editCustomerName) ?>"
            required
        >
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
        <?php $selectedPayment = $editOrder['payment_method'] ?? 'Cash'; ?>
        <select id="payment_method" name="payment_method" required>
            <option value="Cash" <?= strcasecmp($selectedPayment, 'Cash') === 0 ? 'selected' : '' ?>>Cash</option>
            <option value="Card" <?= strcasecmp($selectedPayment, 'Card') === 0 ? 'selected' : '' ?>>Card</option>
            <option value="MBWay" <?= strcasecmp($selectedPayment, 'MBWay') === 0 ? 'selected' : '' ?>>MBWay</option>
        </select>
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
                <?php $customerLabel = ($order['costumer_segment'] ?? '') !== '' ? $order['costumer_segment'] : $order['id_costumer']; ?>
                <tr>
                    <td><?= htmlspecialchars($order['id_order']) ?></td>
                    <td><?= htmlspecialchars($customerLabel) ?></td>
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
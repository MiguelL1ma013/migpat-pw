<?php
require_once __DIR__ . '/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Carrinho — Padaria & Pastelaria';
$message = '';
$error = '';

$allowedPaymentMethods = ['Cash', 'Card', 'MBWay'];

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/**
 * Calcula o próximo ID sequencial no formato ORD06575 com base no maior código ORD existente.
 */
function getNextCartOrderId(PDO $pdo): string
{
    $maxNum = (int) $pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(id_order, 4) AS UNSIGNED)), 0)
         FROM Orders
         WHERE id_order REGEXP '^ORD[0-9]+$'"
    )->fetchColumn();

    $nextNum = $maxNum + 1;
    $numPart = $nextNum <= 99999
        ? str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT)
        : (string) $nextNum;

    return 'ORD' . $numPart;
}

/**
 * Calcula o próximo ID sequencial no formato CUST0001 com base no maior código CUST existente.
 */
function getNextCartCustomerId(PDO $pdo): string
{
    $maxNum = (int) $pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(id_costumer, 5) AS UNSIGNED)), 0)
         FROM Customers
         WHERE id_costumer REGEXP '^CUST[0-9]+$'"
    )->fetchColumn();

    $nextNum = $maxNum + 1;
    $numPart = $nextNum <= 9999
        ? str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT)
        : (string) $nextNum;

    return 'CUST' . $numPart;
}

/**
 * Devolve o id_costumer da conta se já existir; na 1.ª encomenda cria o registo em Customers com nome, idade e género.
 */
function getOrCreateCustomerOnFirstOrder(PDO $pdo, string $customerName, ?int $age, ?string $gender): string
{
    // Reutiliza o id_costumer já associado a esta sessão caso já tenha feito encomenda antes
    if (!empty($_SESSION['user_customer_id'])) {
        $checkId = $pdo->prepare("SELECT id_costumer FROM Customers WHERE id_costumer = :id LIMIT 1");
        $checkId->execute(['id' => (string) $_SESSION['user_customer_id']]);
        $foundById = $checkId->fetchColumn();
        if ($foundById) {
            return (string) $foundById;
        }
    }

    $cleanName = trim($customerName) !== '' ? mb_substr(trim($customerName), 0, 30) : 'Cliente';

    // Reutiliza cliente existente com o mesmo nome para não duplicar registos
    $findStmt = $pdo->prepare(
        "SELECT id_costumer
         FROM Customers
         WHERE LOWER(costumer_segment) = LOWER(:name)
         LIMIT 1"
    );
    $findStmt->execute(['name' => $cleanName]);
    $existingId = $findStmt->fetchColumn();

    if ($existingId) {
        $_SESSION['user_customer_id'] = (string) $existingId;
        return (string) $existingId;
    }

    // Primeira encomenda deste cliente: cria o registo em Customers com os dados preenchidos na conta
    $newCustomerId = getNextCartCustomerId($pdo);
    $insertStmt = $pdo->prepare(
        "INSERT INTO Customers (id_costumer, costumer_age, costumer_gender, costumer_segment, loyalty_member)
         VALUES (:id_costumer, :costumer_age, :costumer_gender, :costumer_segment, 0)"
    );
    $insertStmt->execute([
        'id_costumer' => $newCustomerId,
        'costumer_age' => $age,
        'costumer_gender' => $gender,
        'costumer_segment' => $cleanName,
    ]);

    $_SESSION['user_customer_id'] = $newCustomerId;
    return $newCustomerId;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica a ação submetida (atualizar quantidade, remover ou finalizar compra)
    $action = $_POST['action'] ?? '';

    if ($action === 'update_qty') {
        $idProduct = (int) ($_POST['id_product'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 1);

        if ($idProduct > 0 && isset($_SESSION['cart'][$idProduct])) {
            if ($quantity <= 0) {
                unset($_SESSION['cart'][$idProduct]);
                $message = 'Produto removido do carrinho.';
            } else {
                $_SESSION['cart'][$idProduct] = $quantity;
                $message = 'Quantidade atualizada.';
            }
        }
    } elseif ($action === 'remove') {
        $idProduct = (int) ($_POST['id_product'] ?? 0);
        if ($idProduct > 0 && isset($_SESSION['cart'][$idProduct])) {
            unset($_SESSION['cart'][$idProduct]);
            $message = 'Produto removido do carrinho.';
        }
    } elseif ($action === 'checkout') {
        // Exige sessão iniciada para finalizar compra e envia logo para o login preservando o carrinho
        if (empty($_SESSION['user_id'])) {
            $_SESSION['redirect_after_login'] = '/cart.php';
            header('Location: /admin/login.php?auth_required=1');
            exit;
        }

        if (empty($_SESSION['cart'])) {
            $error = 'O carrinho está vazio.';
        } else {
            $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
            if (!in_array($paymentMethod, $allowedPaymentMethods, true)) {
                $paymentMethod = 'Cash';
            }

            try {
                // Garante que o cliente (na 1.ª encomenda), Orders e Order_Products são gravados em conjunto
                $pdo->beginTransaction();

                $productIds = array_map('intval', array_keys($_SESSION['cart']));
                $placeholders = implode(',', array_fill(0, count($productIds), '?'));
                $stmtProd = $pdo->prepare(
                    "SELECT id_product, product, selling_price
                     FROM Products
                     WHERE id_product IN ($placeholders)"
                );
                $stmtProd->execute($productIds);
                $dbProducts = [];
                foreach ($stmtProd->fetchAll() as $row) {
                    $dbProducts[(int) $row['id_product']] = $row;
                }

                $totalBill = 0.0;
                $validItems = [];
                foreach ($_SESSION['cart'] as $pid => $qty) {
                    $pid = (int) $pid;
                    $qty = (int) $qty;
                    if ($qty > 0 && isset($dbProducts[$pid])) {
                        $price = (float) $dbProducts[$pid]['selling_price'];
                        $totalBill += $price * $qty;
                        $validItems[] = [
                            'id_product' => $pid,
                            'quantity' => $qty,
                        ];
                    }
                }

                if (empty($validItems)) {
                    $pdo->rollBack();
                    $error = 'Não existem produtos válidos no carrinho.';
                } else {
                    $customerName = (string) ($_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? 'Cliente');
                    $customerAge = isset($_SESSION['customer_age']) && $_SESSION['customer_age'] !== null ? (int) $_SESSION['customer_age'] : null;
                    $customerGender = !empty($_SESSION['customer_gender']) ? (string) $_SESSION['customer_gender'] : null;

                    $customerId = getOrCreateCustomerOnFirstOrder($pdo, $customerName, $customerAge, $customerGender);
                    $orderId = getNextCartOrderId($pdo);

                    $stmtOrder = $pdo->prepare(
                        "INSERT INTO Orders (id_order, id_costumer, date, total_bill, payment_method, promotion_applied)
                         VALUES (:id_order, :id_costumer, NOW(), :total_bill, :payment_method, 0)"
                    );
                    $stmtOrder->execute([
                        'id_order' => $orderId,
                        'id_costumer' => $customerId,
                        'total_bill' => round($totalBill, 2),
                        'payment_method' => $paymentMethod,
                    ]);

                    $stmtItem = $pdo->prepare(
                        "INSERT INTO Order_Products (id_order, id_product, quantity)
                         VALUES (:id_order, :id_product, :quantity)"
                    );
                    foreach ($validItems as $item) {
                        $stmtItem->execute([
                            'id_order' => $orderId,
                            'id_product' => $item['id_product'],
                            'quantity' => $item['quantity'],
                        ]);
                    }

                    $pdo->commit();
                    $_SESSION['cart'] = [];
                    $message = 'Encomenda ' . $orderId . ' registada com sucesso.';
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Não foi possível finalizar a encomenda.';
            }
        }
    }
}

$cartItems = [];
$cartTotal = 0.0;
if (!empty($_SESSION['cart'])) {
    $ids = array_map('intval', array_keys($_SESSION['cart']));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT
             Products.id_product,
             Products.product,
             Products.storage_type,
             Products.selling_price,
             Categories.category
         FROM Products
         INNER JOIN Categories ON Products.category_id = Categories.id_category
         WHERE Products.id_product IN ($placeholders)
         ORDER BY Products.product ASC"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $prod) {
        $pid = (int) $prod['id_product'];
        $qty = (int) ($_SESSION['cart'][$pid] ?? 0);
        if ($qty > 0) {
            $subtotal = $qty * (float) $prod['selling_price'];
            $cartTotal += $subtotal;
            $prod['quantity'] = $qty;
            $prod['subtotal'] = $subtotal;
            $cartItems[] = $prod;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<h1>Carrinho de Compras</h1>
<p><a href="/index.php">&larr; Continuar a comprar</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<?php if (empty($cartItems)): ?>
    <p>O teu carrinho está vazio.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>Produto</th>
                <th>Categoria</th>
                <th>Preço Unit.</th>
                <th>Quantidade</th>
                <th>Subtotal</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($cartItems as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['product']) ?></td>
                    <td><?= htmlspecialchars($item['category']) ?></td>
                    <td><?= number_format((float) $item['selling_price'], 2, ',', '.') ?> €</td>
                    <td>
                        <form method="post" action="/cart.php" style="display:inline;">
                            <input type="hidden" name="action" value="update_qty">
                            <input type="hidden" name="id_product" value="<?= (int) $item['id_product'] ?>">
                            <input
                                type="number"
                                name="quantity"
                                min="0"
                                value="<?= (int) $item['quantity'] ?>"
                                style="width:70px;"
                            >
                            <button type="submit">Atualizar</button>
                        </form>
                    </td>
                    <td><?= number_format((float) $item['subtotal'], 2, ',', '.') ?> €</td>
                    <td>
                        <form method="post" action="/cart.php" style="display:inline;">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="id_product" value="<?= (int) $item['id_product'] ?>">
                            <button type="submit">Remover</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <hr>

    <h2>Total: <?= number_format($cartTotal, 2, ',', '.') ?> €</h2>

    <?php if (empty($_SESSION['user_id'])): ?>
        <p>Para finalizar a compra precisas de iniciar sessão ou criar conta.</p>
        <p>
            <a href="/admin/login.php?auth_required=1">Iniciar Sessão</a>
            | <a href="/admin/register.php">Criar Conta</a>
        </p>
    <?php endif; ?>

    <form method="post" action="/cart.php">
        <input type="hidden" name="action" value="checkout">
        <div>
            <label for="payment_method">Método de Pagamento</label><br>
            <select id="payment_method" name="payment_method" required>
                <option value="Cash">Cash</option>
                <option value="Card">Card</option>
                <option value="MBWay">MBWay</option>
            </select>
        </div>
        <br>
        <button type="submit">Finalizar Compra</button>
    </form>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
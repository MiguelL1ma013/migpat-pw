<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Clientes — Backoffice';
$message = '';
$error = '';

$allowedGenders = ['Male', 'Female'];

/**
 * Calcula o próximo ID sequencial no formato CUST0001 com base no maior código CUST existente.
 */
function getNextCustomerId(PDO $pdo): string
{
    // Extrai a parte numérica após 'CUST' para obter o maior número atual na BD
    $maxNum = (int) $pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(id_costumer, 5) AS UNSIGNED)), 0)
         FROM Customers
         WHERE id_costumer REGEXP '^CUST[0-9]+$'"
    )->fetchColumn();

    $nextNum = $maxNum + 1;
    // Mantém 4 dígitos (ex.: CUST0001); se passar de 9999 acompanha o número
    $numPart = $nextNum <= 9999
        ? str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT)
        : (string) $nextNum;

    return 'CUST' . $numPart;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica qual operação do formulário (criar, editar ou eliminar) foi submetida
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $customerName = trim($_POST['customer_name'] ?? '');
        $ageRaw = trim($_POST['costumer_age'] ?? '');
        $age = ($ageRaw !== '') ? (int) $ageRaw : null;
        $genderRaw = trim($_POST['costumer_gender'] ?? '');
        $gender = in_array($genderRaw, $allowedGenders, true) ? $genderRaw : null;
        // Converte a checkbox para inteiro compatível com BOOLEAN no MySQL
        $loyalty = isset($_POST['loyalty_member']) ? 1 : 0;

        if ($customerName === '') {
            $error = 'Indica o nome do cliente.';
        } else {
            try {
                $idCostumer = getNextCustomerId($pdo);
                $stmt = $pdo->prepare(
                    "INSERT INTO Customers (id_costumer, costumer_age, costumer_gender, costumer_segment, loyalty_member)
                     VALUES (:id_costumer, :costumer_age, :costumer_gender, :costumer_segment, :loyalty_member)"
                );
                $stmt->execute([
                    'id_costumer' => $idCostumer,
                    'costumer_age' => $age,
                    'costumer_gender' => $gender,
                    'costumer_segment' => $customerName,
                    'loyalty_member' => $loyalty,
                ]);
                $message = 'Cliente ' . $idCostumer . ' criado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível criar o cliente.';
            }
        }
    } elseif ($action === 'update') {
        $idCostumer = trim($_POST['id_costumer'] ?? '');
        $customerName = trim($_POST['customer_name'] ?? '');
        $ageRaw = trim($_POST['costumer_age'] ?? '');
        $age = ($ageRaw !== '') ? (int) $ageRaw : null;
        $genderRaw = trim($_POST['costumer_gender'] ?? '');
        $gender = in_array($genderRaw, $allowedGenders, true) ? $genderRaw : null;
        $loyalty = isset($_POST['loyalty_member']) ? 1 : 0;

        if ($idCostumer === '' || $customerName === '') {
            $error = 'Dados inválidos para atualizar o cliente.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE Customers
                     SET costumer_age = :costumer_age,
                         costumer_gender = :costumer_gender,
                         costumer_segment = :costumer_segment,
                         loyalty_member = :loyalty_member
                     WHERE id_costumer = :id_costumer"
                );
                $stmt->execute([
                    'costumer_age' => $age,
                    'costumer_gender' => $gender,
                    'costumer_segment' => $customerName,
                    'loyalty_member' => $loyalty,
                    'id_costumer' => $idCostumer,
                ]);
                $message = 'Cliente ' . $idCostumer . ' atualizado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar o cliente.';
            }
        }
    } elseif ($action === 'delete') {
        $idCostumer = trim($_POST['id_costumer'] ?? '');
        if ($idCostumer === '') {
            $error = 'Cliente inválido para eliminar.';
        } else {
            try {
                // Apaga primeiro os itens das encomendas, depois as encomendas e por fim o cliente
                $pdo->beginTransaction();

                $stmtOrderIds = $pdo->prepare("SELECT id_order FROM Orders WHERE id_costumer = :id_costumer");
                $stmtOrderIds->execute(['id_costumer' => $idCostumer]);
                $orderIds = $stmtOrderIds->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($orderIds)) {
                    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
                    $stmtDelItems = $pdo->prepare("DELETE FROM Order_Products WHERE id_order IN ($placeholders)");
                    $stmtDelItems->execute($orderIds);
                }

                $stmtDelOrders = $pdo->prepare("DELETE FROM Orders WHERE id_costumer = :id_costumer");
                $stmtDelOrders->execute(['id_costumer' => $idCostumer]);

                $stmtDelCustomer = $pdo->prepare("DELETE FROM Customers WHERE id_costumer = :id_costumer");
                $stmtDelCustomer->execute(['id_costumer' => $idCostumer]);

                $pdo->commit();
                $message = 'Cliente e respetivas encomendas eliminados com sucesso.';
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Não foi possível eliminar o cliente e as suas encomendas.';
            }
        }
    }
}

// Carrega o cliente indicado em ?edit=ID para preencher o formulário de edição
$editCustomer = null;
if (isset($_GET['edit'])) {
    $editId = trim($_GET['edit']);
    if ($editId !== '') {
        $stmt = $pdo->prepare(
            "SELECT id_costumer, costumer_age, costumer_gender, costumer_segment, loyalty_member
             FROM Customers
             WHERE id_costumer = :id_costumer"
        );
        $stmt->execute(['id_costumer' => $editId]);
        $editCustomer = $stmt->fetch();
    }
}

// Ordena do maior ID numérico após 'CUST' para o menor (e usa id_costumer como desempate)
$customers = $pdo->query(
    "SELECT id_costumer, costumer_age, costumer_gender, costumer_segment, loyalty_member
     FROM Customers
     ORDER BY CAST(SUBSTRING(id_costumer, 5) AS UNSIGNED) DESC, id_costumer DESC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Gerir Clientes</h1>
<p><a href="/admin/dashboard.php">&larr; Voltar ao Dashboard</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editCustomer ? 'Editar Cliente (' . htmlspecialchars($editCustomer['id_order'] ?? $editCustomer['id_costumer']) . ')' : 'Novo Cliente' ?></h2>
<form method="post" action="/admin/customers.php">
    <!-- Alterna o mesmo formulário entre criar e editar; o ID CUST0001 é gerado automaticamente -->
    <input type="hidden" name="action" value="<?= $editCustomer ? 'update' : 'create' ?>">
    <?php if ($editCustomer): ?>
        <input type="hidden" name="id_costumer" value="<?= htmlspecialchars($editCustomer['id_costumer']) ?>">
    <?php endif; ?>

    <div>
        <label for="customer_name">Nome do Cliente</label><br>
        <input
            type="text"
            id="customer_name"
            name="customer_name"
            maxlength="30"
            value="<?= htmlspecialchars($editCustomer['costumer_segment'] ?? '') ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="costumer_age">Idade</label><br>
        <input
            type="number"
            min="0"
            max="255"
            id="costumer_age"
            name="costumer_age"
            value="<?= htmlspecialchars((string) ($editCustomer['costumer_age'] ?? '')) ?>"
        >
    </div>
    <br>

    <div>
        <label for="costumer_gender">Género</label><br>
        <?php $selectedGender = $editCustomer['costumer_gender'] ?? ''; ?>
        <select id="costumer_gender" name="costumer_gender">
            <option value="">-- Seleciona --</option>
            <option value="Male" <?= strcasecmp($selectedGender, 'Male') === 0 ? 'selected' : '' ?>>Male</option>
            <option value="Female" <?= strcasecmp($selectedGender, 'Female') === 0 ? 'selected' : '' ?>>Female</option>
        </select>
    </div>
    <br>

    <div>
        <label>
            <input
                type="checkbox"
                name="loyalty_member"
                value="1"
                <?= !empty($editCustomer['loyalty_member']) ? 'checked' : '' ?>
            >
            Membro de Fidelização
        </label>
    </div>
    <br>

    <button type="submit"><?= $editCustomer ? 'Guardar Alterações' : 'Criar' ?></button>
    <?php if ($editCustomer): ?>
        <a href="/admin/customers.php">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Clientes Existentes</h2>
<?php if (empty($customers)): ?>
    <p>Ainda não existem clientes registados.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome do Cliente</th>
                <th>Idade</th>
                <th>Género</th>
                <th>Fidelização</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($customers as $cust): ?>
                <tr>
                    <td><?= htmlspecialchars($cust['id_costumer']) ?></td>
                    <td><?= htmlspecialchars($cust['costumer_segment'] ?? '-') ?></td>
                    <td><?= htmlspecialchars((string) ($cust['costumer_age'] ?? '-')) ?></td>
                    <td><?= htmlspecialchars($cust['costumer_gender'] ?? '-') ?></td>
                    <td><?= !empty($cust['loyalty_member']) ? 'Sim' : 'Não' ?></td>
                    <td>
                        <a href="/admin/customers.php?edit=<?= urlencode($cust['id_costumer']) ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/customers.php"
                            style="display:inline;"
                            onsubmit="return confirm('Atenção: se apagares este cliente, apagas também todas as encomendas associadas a ele. Continuar?');"
                        >
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_costumer" value="<?= htmlspecialchars($cust['id_costumer']) ?>">
                            <button type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
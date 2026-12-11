<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Clientes — Backoffice';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica qual operação do formulário (criar, editar ou eliminar) foi submetida
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $idCostumer = trim($_POST['id_costumer'] ?? '');
        $ageRaw = trim($_POST['costumer_age'] ?? '');
        $age = ($ageRaw !== '') ? (int) $ageRaw : null;
        $gender = trim($_POST['costumer_gender'] ?? '');
        $segment = trim($_POST['costumer_segment'] ?? '');
        // Converte a checkbox para inteiro compatível com BOOLEAN no MySQL
        $loyalty = isset($_POST['loyalty_member']) ? 1 : 0;

        if ($idCostumer === '') {
            $error = 'Indica o ID do cliente.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO Customers (id_costumer, costumer_age, costumer_gender, costumer_segment, loyalty_member)
                     VALUES (:id_costumer, :costumer_age, :costumer_gender, :costumer_segment, :loyalty_member)"
                );
                $stmt->execute([
                    'id_costumer' => $idCostumer,
                    'costumer_age' => $age,
                    'costumer_gender' => $gender !== '' ? $gender : null,
                    'costumer_segment' => $segment !== '' ? $segment : null,
                    'loyalty_member' => $loyalty,
                ]);
                $message = 'Cliente criado com sucesso.';
            } catch (PDOException $e) {
                // Captura chave primária duplicada (id_costumer já existe)
                $error = 'Não foi possível criar o cliente (verifica se o ID já existe).';
            }
        }
    } elseif ($action === 'update') {
        $idCostumer = trim($_POST['id_costumer'] ?? '');
        $ageRaw = trim($_POST['costumer_age'] ?? '');
        $age = ($ageRaw !== '') ? (int) $ageRaw : null;
        $gender = trim($_POST['costumer_gender'] ?? '');
        $segment = trim($_POST['costumer_segment'] ?? '');
        $loyalty = isset($_POST['loyalty_member']) ? 1 : 0;

        if ($idCostumer === '') {
            $error = 'Cliente inválido para atualizar.';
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
                    'costumer_gender' => $gender !== '' ? $gender : null,
                    'costumer_segment' => $segment !== '' ? $segment : null,
                    'loyalty_member' => $loyalty,
                    'id_costumer' => $idCostumer,
                ]);
                $message = 'Cliente atualizado com sucesso.';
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
                $stmt = $pdo->prepare("DELETE FROM Customers WHERE id_costumer = :id_costumer");
                $stmt->execute(['id_costumer' => $idCostumer]);
                $message = 'Cliente eliminado com sucesso.';
            } catch (PDOException $e) {
                // Bloqueia remoção se o cliente tiver encomendas associadas (ON DELETE RESTRICT)
                $error = 'Não foi possível eliminar o cliente (pode ter encomendas associadas).';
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

$customers = $pdo->query(
    "SELECT id_costumer, costumer_age, costumer_gender, costumer_segment, loyalty_member
     FROM Customers
     ORDER BY id_costumer ASC"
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

<h2><?= $editCustomer ? 'Editar Cliente' : 'Novo Cliente' ?></h2>
<form method="post" action="/admin/customers.php">
    <!-- Alterna o mesmo formulário entre inserir e atualizar -->
    <input type="hidden" name="action" value="<?= $editCustomer ? 'update' : 'create' ?>">

    <div>
        <label for="id_costumer">ID do Cliente</label><br>
        <input
            type="text"
            id="id_costumer"
            name="id_costumer"
            maxlength="10"
            value="<?= htmlspecialchars($editCustomer['id_costumer'] ?? '') ?>"
            <?= $editCustomer ? 'readonly' : 'required' ?>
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
        <input
            type="text"
            id="costumer_gender"
            name="costumer_gender"
            maxlength="10"
            value="<?= htmlspecialchars($editCustomer['costumer_gender'] ?? '') ?>"
        >
    </div>
    <br>

    <div>
        <label for="costumer_segment">Segmento</label><br>
        <input
            type="text"
            id="costumer_segment"
            name="costumer_segment"
            maxlength="30"
            value="<?= htmlspecialchars($editCustomer['costumer_segment'] ?? '') ?>"
        >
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
                <th>Idade</th>
                <th>Género</th>
                <th>Segmento</th>
                <th>Fidelização</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($customers as $cust): ?>
                <tr>
                    <td><?= htmlspecialchars($cust['id_costumer']) ?></td>
                    <td><?= htmlspecialchars((string) ($cust['costumer_age'] ?? '-')) ?></td>
                    <td><?= htmlspecialchars($cust['costumer_gender'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($cust['costumer_segment'] ?? '-') ?></td>
                    <td><?= !empty($cust['loyalty_member']) ? 'Sim' : 'Não' ?></td>
                    <td>
                        <a href="/admin/customers.php?edit=<?= urlencode($cust['id_costumer']) ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/customers.php"
                            style="display:inline;"
                            onsubmit="return confirm('Eliminar este cliente?');"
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
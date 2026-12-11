Cria o ficheiro admin/stores.php e cola:
PHP

<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Lojas — Backoffice';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Distingue qual dos formulários da página (criar, editar ou eliminar) foi submetido
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $storeName = trim($_POST['store_name'] ?? '');
        if ($storeName === '') {
            $error = 'Indica o nome da loja.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO Stores (store_name) VALUES (:store_name)");
                $stmt->execute(['store_name' => $storeName]);
                $message = 'Loja criada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível criar a loja (verifica se já existe).';
            }
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['id_store'] ?? 0);
        $storeName = trim($_POST['store_name'] ?? '');
        if ($id <= 0 || $storeName === '') {
            $error = 'Dados inválidos para atualizar a loja.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE Stores SET store_name = :store_name WHERE id_store = :id_store"
                );
                $stmt->execute([
                    'store_name' => $storeName,
                    'id_store' => $id,
                ]);
                $message = 'Loja atualizada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar a loja.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id_store'] ?? 0);
        if ($id <= 0) {
            $error = 'Loja inválida para eliminar.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM Stores WHERE id_store = :id_store");
                $stmt->execute(['id_store' => $id]);
                $message = 'Loja eliminada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível eliminar a loja.';
            }
        }
    }
}

// Carrega os dados da loja quando o utilizador clica em "Editar" na tabela
$editStore = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $pdo->prepare(
            "SELECT id_store, store_name FROM Stores WHERE id_store = :id_store"
        );
        $stmt->execute(['id_store' => $editId]);
        $editStore = $stmt->fetch();
    }
}

$stores = $pdo->query(
    "SELECT id_store, store_name FROM Stores ORDER BY id_store ASC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Gerir Lojas</h1>
<p><a href="/admin/dashboard.php">&larr; Voltar ao Dashboard</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editStore ? 'Editar Loja' : 'Nova Loja' ?></h2>
<form method="post" action="/admin/stores.php">
    <!-- Alterna o mesmo formulário entre modo criar e modo editar -->
    <input type="hidden" name="action" value="<?= $editStore ? 'update' : 'create' ?>">
    <?php if ($editStore): ?>
        <input type="hidden" name="id_store" value="<?= (int) $editStore['id_store'] ?>">
    <?php endif; ?>

    <label for="store_name">Nome da Loja</label><br>
    <input
        type="text"
        id="store_name"
        name="store_name"
        value="<?= htmlspecialchars($editStore['store_name'] ?? '') ?>"
        required
    >
    <button type="submit"><?= $editStore ? 'Guardar Alterações' : 'Criar' ?></button>
    <?php if ($editStore): ?>
        <a href="/admin/stores.php">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Lojas Existentes</h2>
<?php if (empty($stores)): ?>
    <p>Ainda não existem lojas registadas.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>ID</th>
                <th>Loja</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($stores as $store): ?>
                <tr>
                    <td><?= (int) $store['id_store'] ?></td>
                    <td><?= htmlspecialchars($store['store_name']) ?></td>
                    <td>
                        <a href="/admin/stores.php?edit=<?= (int) $store['id_store'] ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/stores.php"
                            style="display:inline;"
                            onsubmit="return confirm('Eliminar esta loja?');"
                        >
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_store" value="<?= (int) $store['id_store'] ?>">
                            <button type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
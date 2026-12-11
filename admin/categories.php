<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Categorias — Backoffice';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica qual operação do formulário (criar, editar ou eliminar) foi submetida
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $categoryName = trim($_POST['category'] ?? '');
        if ($categoryName === '') {
            $error = 'Indica o nome da categoria.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO Categories (category) VALUES (:category)");
                $stmt->execute(['category' => $categoryName]);
                $message = 'Categoria criada com sucesso.';
            } catch (PDOException $e) {
                // Captura falhas como nomes duplicados (coluna UNIQUE na BD)
                $error = 'Não foi possível criar a categoria (verifica se já existe).';
            }
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['id_category'] ?? 0);
        $categoryName = trim($_POST['category'] ?? '');
        if ($id <= 0 || $categoryName === '') {
            $error = 'Dados inválidos para atualizar a categoria.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE Categories SET category = :category WHERE id_category = :id_category"
                );
                $stmt->execute([
                    'category' => $categoryName,
                    'id_category' => $id,
                ]);
                $message = 'Categoria atualizada com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar a categoria.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id_category'] ?? 0);
        if ($id <= 0) {
            $error = 'Categoria inválida para eliminar.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM Categories WHERE id_category = :id_category");
                $stmt->execute(['id_category' => $id]);
                $message = 'Categoria eliminada com sucesso.';
            } catch (PDOException $e) {
                // Bloqueia remoção quando há restrição de chave estrangeira em Products (ON DELETE RESTRICT)
                $error = 'Não foi possível eliminar a categoria (pode estar associada a produtos).';
            }
        }
    }
}

// Pré-carrega a categoria selecionada via ?edit=ID para preencher o formulário de edição
$editCategory = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $pdo->prepare(
            "SELECT id_category, category FROM Categories WHERE id_category = :id_category"
        );
        $stmt->execute(['id_category' => $editId]);
        $editCategory = $stmt->fetch();
    }
}

$categories = $pdo->query(
    "SELECT id_category, category FROM Categories ORDER BY id_category ASC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Gerir Categorias</h1>
<p><a href="/admin/dashboard.php">&larr; Voltar ao Dashboard</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editCategory ? 'Editar Categoria' : 'Nova Categoria' ?></h2>
<form method="post" action="/admin/categories.php">
    <!-- Alterna o mesmo formulário entre inserção ('create') e atualização ('update') -->
    <input type="hidden" name="action" value="<?= $editCategory ? 'update' : 'create' ?>">
    <?php if ($editCategory): ?>
        <input type="hidden" name="id_category" value="<?= (int) $editCategory['id_category'] ?>">
    <?php endif; ?>

    <label for="category">Nome da Categoria</label><br>
    <input
        type="text"
        id="category"
        name="category"
        value="<?= htmlspecialchars($editCategory['category'] ?? '') ?>"
        required
    >
    <button type="submit"><?= $editCategory ? 'Guardar Alterações' : 'Criar' ?></button>
    <?php if ($editCategory): ?>
        <a href="/admin/categories.php">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Categorias Existentes</h2>
<?php if (empty($categories)): ?>
    <p>Ainda não existem categorias.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>ID</th>
                <th>Categoria</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($categories as $cat): ?>
                <tr>
                    <td><?= (int) $cat['id_category'] ?></td>
                    <td><?= htmlspecialchars($cat['category']) ?></td>
                    <td>
                        <a href="/admin/categories.php?edit=<?= (int) $cat['id_category'] ?>">Editar</a>
                        <form
                            method="post"
                            action="/admin/categories.php"
                            style="display:inline;"
                            onsubmit="return confirm('Eliminar esta categoria?');"
                        >
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_category" value="<?= (int) $cat['id_category'] ?>">
                            <button type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
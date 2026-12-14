<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

$pageTitle = 'Gerir Utilizadores — Backoffice';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Identifica a ação submetida (criar, editar ou eliminar)
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $userName = trim($_POST['user_name'] ?? '');
        $password = $_POST['user_password'] ?? '';
        $role = ($_POST['user_role'] ?? 'user') === 'admin' ? 'admin' : 'user';

        if ($userName === '' || $password === '') {
            $error = 'Preenche o nome de utilizador e a palavra-passe.';
        } else {
            try {
                // Gera hash seguro da palavra-passe antes de guardar na BD
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    "INSERT INTO Users (user_name, user_password, user_role)
                     VALUES (:user_name, :user_password, :user_role)"
                );
                $stmt->execute([
                    'user_name' => $userName,
                    'user_password' => $hash,
                    'user_role' => $role,
                ]);
                $message = 'Utilizador criado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível criar o utilizador (verifica se o nome já existe).';
            }
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['id_users'] ?? 0);
        $userName = trim($_POST['user_name'] ?? '');
        $password = $_POST['user_password'] ?? '';
        $role = ($_POST['user_role'] ?? 'user') === 'admin' ? 'admin' : 'user';

        if ($id <= 0 || $userName === '') {
            $error = 'Dados inválidos para atualizar o utilizador.';
        } else {
            try {
                if ($password !== '') {
                    // Atualiza também a palavra-passe apenas se foi preenchido um novo valor
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare(
                        "UPDATE Users
                         SET user_name = :user_name, user_password = :user_password, user_role = :user_role
                         WHERE id_users = :id_users"
                    );
                    $stmt->execute([
                        'user_name' => $userName,
                        'user_password' => $hash,
                        'user_role' => $role,
                        'id_users' => $id,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE Users
                         SET user_name = :user_name, user_role = :user_role
                         WHERE id_users = :id_users"
                    );
                    $stmt->execute([
                        'user_name' => $userName,
                        'user_role' => $role,
                        'id_users' => $id,
                    ]);
                }
                $message = 'Utilizador atualizado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível atualizar o utilizador.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id_users'] ?? 0);
        // Impede que o administrador apague a própria conta enquanto tem sessão ativa
        if ($id <= 0 || $id === (int) ($_SESSION['user_id'] ?? 0)) {
            $error = 'Não é possível eliminar este utilizador.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM Users WHERE id_users = :id_users");
                $stmt->execute(['id_users' => $id]);
                $message = 'Utilizador eliminado com sucesso.';
            } catch (PDOException $e) {
                $error = 'Não foi possível eliminar o utilizador.';
            }
        }
    }
}

$editUser = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $pdo->prepare(
            "SELECT id_users, user_name, user_role FROM Users WHERE id_users = :id_users"
        );
        $stmt->execute(['id_users' => $editId]);
        $editUser = $stmt->fetch();
    }
}

$users = $pdo->query(
    "SELECT id_users, user_name, user_role FROM Users ORDER BY id_users ASC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Gerir Utilizadores</h1>
<p><a href="/admin/dashboard.php">&larr; Voltar ao Dashboard</a></p>

<?php if ($message !== ''): ?>
    <p><strong><?= htmlspecialchars($message) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<h2><?= $editUser ? 'Editar Utilizador' : 'Novo Utilizador' ?></h2>
<form method="post" action="/admin/users.php">
    <!-- Alterna o mesmo formulário entre criar e editar -->
    <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
    <?php if ($editUser): ?>
        <input type="hidden" name="id_users" value="<?= (int) $editUser['id_users'] ?>">
    <?php endif; ?>

    <div>
        <label for="user_name">Utilizador</label><br>
        <input
            type="text"
            id="user_name"
            name="user_name"
            maxlength="50"
            value="<?= htmlspecialchars($editUser['user_name'] ?? '') ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="user_password">
            Palavra-passe <?= $editUser ? '(deixar em branco para manter a atual)' : '' ?>
        </label><br>
        <input
            type="password"
            id="user_password"
            name="user_password"
            <?= $editUser ? '' : 'required' ?>
        >
    </div>
    <br>

    <div>
        <label for="user_role">Perfil</label><br>
        <?php $selectedRole = $editUser['user_role'] ?? 'user'; ?>
        <select id="user_role" name="user_role">
            <option value="user" <?= $selectedRole === 'user' ? 'selected' : '' ?>>user</option>
            <option value="admin" <?= $selectedRole === 'admin' ? 'selected' : '' ?>>admin</option>
        </select>
    </div>
    <br>

    <button type="submit"><?= $editUser ? 'Guardar Alterações' : 'Criar' ?></button>
    <?php if ($editUser): ?>
        <a href="/admin/users.php">Cancelar</a>
    <?php endif; ?>
</form>

<hr>

<h2>Utilizadores Existentes</h2>
<?php if (empty($users)): ?>
    <p>Ainda não existem utilizadores registados.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th>ID</th>
                <th>Utilizador</th>
                <th>Perfil</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= (int) $u['id_users'] ?></td>
                    <td><?= htmlspecialchars($u['user_name']) ?></td>
                    <td><?= htmlspecialchars($u['user_role']) ?></td>
                    <td>
                        <a href="/admin/users.php?edit=<?= (int) $u['id_users'] ?>">Editar</a>
                        <?php if ((int) $u['id_users'] !== (int) ($_SESSION['user_id'] ?? 0)): ?>
                            <form
                                method="post"
                                action="/admin/users.php"
                                style="display:inline;"
                                onsubmit="return confirm('Eliminar este utilizador?');"
                            >
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id_users" value="<?= (int) $u['id_users'] ?>">
                                <button type="submit">Eliminar</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
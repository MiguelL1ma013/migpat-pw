<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    if (($_SESSION['user_role'] ?? '') === 'admin') {
        header('Location: /admin/dashboard.php');
    } else {
        header('Location: /index.php');
    }
    exit;
}

$pageTitle = 'Login — Área de Gestão';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['user_name'] ?? '');
    $password = $_POST['user_password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Preenche o utilizador e a palavra-passe.';
    } else {
        $stmt = $pdo->prepare(
            "SELECT id_users, user_name, user_password, user_role
             FROM Users
             WHERE user_name = :user_name
             LIMIT 1"
        );
        $stmt->execute(['user_name' => $username]);
        $user = $stmt->fetch();

        $passwordValid = false;
        if ($user) {
            if (password_verify($password, $user['user_password']) || hash_equals($user['user_password'], $password)) {
                $passwordValid = true;
            }
        }

        if ($user && $passwordValid) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id_users'];
            $_SESSION['user_name'] = $user['user_name'];
            $_SESSION['user_role'] = $user['user_role'];

            if ($user['user_role'] === 'admin') {
                header('Location: /admin/dashboard.php');
            } else {
                header('Location: /index.php');
            }
            exit;
        }

        $error = 'Credenciais inválidas.';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<h1>Área de Gestão — Login</h1>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<form method="post" action="">
    <div>
        <label for="user_name">Utilizador</label><br>
        <input type="text" id="user_name" name="user_name" required>
    </div>
    <br>
    <div>
        <label for="user_password">Palavra-passe</label><br>
        <input type="password" id="user_password" name="user_password" required>
    </div>
    <br>
    <button type="submit">Entrar</button>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
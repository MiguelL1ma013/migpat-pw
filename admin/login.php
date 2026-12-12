<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Iniciar Sessão — Padaria & Pastelaria';
$error = '';
$authNotice = isset($_GET['auth_required']) ? 'Inicia sessão ou cria conta para finalizar a compra.' : '';

/**
 * Carrega a ligação PDO a partir dos caminhos possíveis.
 */
function loadLoginDbConnection(): ?\PDO
{
    $dbCandidates = [
        __DIR__ . '/../config/db.php',
        __DIR__ . '/../../config/db.php',
        $_SERVER['DOCUMENT_ROOT'] . '/config/db.php',
    ];

    foreach ($dbCandidates as $dbPath) {
        if (is_file($dbPath)) {
            require_once $dbPath;
            if (isset($pdo) && $pdo instanceof \PDO) {
                return $pdo;
            }
        }
    }

    return null;
}

$pdo = loadLoginDbConnection();

if ($pdo === null) {
    $error = 'Erro de ligação à base de dados.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null && $error === '') {
    $userName = trim($_POST['user_name'] ?? '');
    $password = (string) ($_POST['user_password'] ?? '');

    if ($userName === '' || $password === '') {
        $error = 'Preenche o utilizador e a palavra-passe.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "SELECT id_users, user_name, user_password, user_role
                 FROM Users
                 WHERE user_name = :user_name
                 LIMIT 1"
            );
            $stmt->execute(['user_name' => $userName]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);

            $storedPassword = (string) ($user['user_password'] ?? '');
            $isValid = false;

            if ($user && $storedPassword !== '') {
                if (password_verify($password, $storedPassword)) {
                    $isValid = true;
                } elseif (!str_starts_with($storedPassword, '$2y$') && !str_starts_with($storedPassword, '$2a$') && !str_starts_with($storedPassword, '$argon2') && hash_equals($storedPassword, $password)) {
                    $isValid = true;
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $upgradeStmt = $pdo->prepare("UPDATE Users SET user_password = :hash WHERE id_users = :id");
                    $upgradeStmt->execute([
                        'hash' => $newHash,
                        'id' => (int) $user['id_users'],
                    ]);
                }
            }

            if ($isValid) {
                $userId = (int) $user['id_users'];
                $loginName = (string) $user['user_name'];

                $_SESSION['user_id'] = $userId;
                $_SESSION['user_name'] = $loginName;
                $_SESSION['user_role'] = (string) $user['user_role'];

                // Se já existir cliente criado para esta conta na BD, usa o nome guardado em Customers; senão usa user_name
                $candidateCustId = 'CUST' . str_pad((string) $userId, 4, '0', STR_PAD_LEFT);
                $custStmt = $pdo->prepare("SELECT costumer_segment FROM Customers WHERE id_costumer = :id LIMIT 1");
                $custStmt->execute(['id' => $candidateCustId]);
                $dbCustomerName = $custStmt->fetchColumn();
                $_SESSION['customer_name'] = ($dbCustomerName !== false && trim((string) $dbCustomerName) !== '')
                    ? (string) $dbCustomerName
                    : $loginName;

                $redirectTo = $_SESSION['redirect_after_login'] ?? null;
                unset($_SESSION['redirect_after_login']);

                if ($redirectTo !== null && $redirectTo !== '') {
                    header('Location: ' . $redirectTo);
                    exit;
                }

                if ($user['user_role'] === 'admin') {
                    header('Location: /admin/dashboard.php');
                } else {
                    header('Location: /index.php');
                }
                exit;
            }

            $error = 'Credenciais inválidas.';
        } catch (\Throwable $e) {
            $error = 'Erro ao validar as credenciais.';
        }
    }
}

$headerLoaded = false;
$headerCandidates = [
    __DIR__ . '/../includes/header.php',
    __DIR__ . '/../../includes/header.php',
    $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php',
];
foreach ($headerCandidates as $headerPath) {
    if (is_file($headerPath)) {
        require_once $headerPath;
        $headerLoaded = true;
        break;
    }
}
if (!$headerLoaded) {
    echo '<!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8"><title>' . htmlspecialchars($pageTitle) . '</title></head><body>';
}
?>

<h1>Iniciar Sessão</h1>

<?php if ($authNotice !== '' && $error === ''): ?>
    <p><strong><?= htmlspecialchars($authNotice) ?></strong></p>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<form method="post" action="/admin/login.php">
    <div>
        <label for="user_name">Utilizador</label><br>
        <input type="text" id="user_name" name="user_name" maxlength="50" required>
    </div>
    <br>

    <div>
        <label for="user_password">Palavra-passe</label><br>
        <input type="password" id="user_password" name="user_password" required>
    </div>
    <br>

    <button type="submit">Entrar</button>
</form>

<p>Ainda não tens conta? <a href="/admin/register.php">Criar conta</a></p>

<?php
$footerLoaded = false;
$footerCandidates = [
    __DIR__ . '/../includes/footer.php',
    __DIR__ . '/../../includes/footer.php',
    $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php',
];
foreach ($footerCandidates as $footerPath) {
    if (is_file($footerPath)) {
        require_once $footerPath;
        $footerLoaded = true;
        break;
    }
}
if (!$footerLoaded) {
    echo '</body></html>';
}
?>
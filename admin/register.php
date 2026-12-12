<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Criar Conta — Padaria & Pastelaria';
$error = '';
$allowedGenders = ['Male', 'Female'];

/**
 * Carrega a ligação PDO a partir dos caminhos possíveis.
 */
function loadRegisterDbConnection(): ?\PDO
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

$pdo = loadRegisterDbConnection();

if ($pdo === null) {
    $error = 'Erro de ligação à base de dados.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null && $error === '') {
    $customerName = trim($_POST['customer_name'] ?? '');
    $ageRaw = trim($_POST['costumer_age'] ?? '');
    $age = ($ageRaw !== '') ? (int) $ageRaw : null;
    $genderRaw = trim($_POST['costumer_gender'] ?? '');
    $gender = in_array($genderRaw, $allowedGenders, true) ? $genderRaw : null;
    $userName = trim($_POST['user_name'] ?? '');
    $password = (string) ($_POST['user_password'] ?? '');
    $passwordConfirm = (string) ($_POST['user_password_confirm'] ?? '');

    if ($customerName === '' || $userName === '' || $password === '' || $passwordConfirm === '') {
        $error = 'Preenche o nome, o utilizador e a palavra-passe.';
    } elseif ($age !== null && ($age < 0 || $age > 255)) {
        $error = 'Indica uma idade válida.';
    } elseif (strlen($customerName) > 30) {
        $error = 'O nome não pode ter mais de 30 caracteres.';
    } elseif (strlen($userName) > 50) {
        $error = 'O utilizador não pode ter mais de 50 caracteres.';
    } elseif ($password !== $passwordConfirm) {
        $error = 'As palavras-passe não coincidem.';
    } else {
        try {
            $checkStmt = $pdo->prepare("SELECT id_users FROM Users WHERE user_name = :user_name LIMIT 1");
            $checkStmt->execute(['user_name' => $userName]);

            if ($checkStmt->fetch()) {
                $error = 'Esse nome de utilizador já existe.';
            } else {
                // Regista em Users e guarda dados de cliente na sessão para inserir em Customers na 1.ª compra
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $insertStmt = $pdo->prepare(
                    "INSERT INTO Users (user_name, user_password, user_role)
                     VALUES (:user_name, :user_password, 'user')"
                );
                $insertStmt->execute([
                    'user_name' => $userName,
                    'user_password' => $passwordHash,
                ]);

                $idStmt = $pdo->prepare("SELECT id_users FROM Users WHERE user_name = :user_name LIMIT 1");
                $idStmt->execute(['user_name' => $userName]);
                $newUserId = (int) ($idStmt->fetchColumn() ?: $pdo->lastInsertId());

                $_SESSION['user_id'] = $newUserId;
                $_SESSION['user_name'] = $userName;
                $_SESSION['user_role'] = 'user';
                $_SESSION['customer_name'] = $customerName;
                $_SESSION['customer_age'] = $age;
                $_SESSION['customer_gender'] = $gender;

                $redirectTo = $_SESSION['redirect_after_login'] ?? '/index.php';
                unset($_SESSION['redirect_after_login']);
                header('Location: ' . $redirectTo);
                exit;
            }
        } catch (\Throwable $e) {
            $error = 'Não foi possível criar a conta: ' . $e->getMessage();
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

<h1>Criar Conta</h1>

<?php if ($error !== ''): ?>
    <p><strong><?= htmlspecialchars($error) ?></strong></p>
<?php endif; ?>

<form method="post" action="/admin/register.php">
    <div>
        <label for="customer_name">Nome do Cliente</label><br>
        <input
            type="text"
            id="customer_name"
            name="customer_name"
            maxlength="30"
            value="<?= htmlspecialchars($_POST['customer_name'] ?? '') ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="costumer_age">Idade</label><br>
        <input
            type="number"
            id="costumer_age"
            name="costumer_age"
            min="0"
            max="255"
            value="<?= htmlspecialchars($_POST['costumer_age'] ?? '') ?>"
        >
    </div>
    <br>

    <div>
        <label for="costumer_gender">Género</label><br>
        <?php $selectedGender = $_POST['costumer_gender'] ?? ''; ?>
        <select id="costumer_gender" name="costumer_gender">
            <option value="">-- Seleciona --</option>
            <option value="Male" <?= $selectedGender === 'Male' ? 'selected' : '' ?>>Male</option>
            <option value="Female" <?= $selectedGender === 'Female' ? 'selected' : '' ?>>Female</option>
        </select>
    </div>
    <br>

    <div>
        <label for="user_name">Utilizador</label><br>
        <input
            type="text"
            id="user_name"
            name="user_name"
            maxlength="50"
            value="<?= htmlspecialchars($_POST['user_name'] ?? '') ?>"
            required
        >
    </div>
    <br>

    <div>
        <label for="user_password">Palavra-passe</label><br>
        <input type="password" id="user_password" name="user_password" required>
    </div>
    <br>

    <div>
        <label for="user_password_confirm">Confirmar Palavra-passe</label><br>
        <input type="password" id="user_password_confirm" name="user_password_confirm" required>
    </div>
    <br>

    <button type="submit">Criar Conta</button>
</form>

<p><a href="/admin/login.php">Já tens conta? Iniciar sessão</a></p>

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
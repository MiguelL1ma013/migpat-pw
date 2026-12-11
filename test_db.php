<?php
require_once __DIR__ . '/config/db.php';

try {
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo "Ligação OK à base de dados!<br>";
    echo "Tabelas encontradas (" . count($tables) . "):<br>";
    foreach ($tables as $table) {
        echo "- " . htmlspecialchars($table) . "<br>";
    }
} catch (PDOException $e) {
    echo "Erro ao consultar tabelas: " . htmlspecialchars($e->getMessage());
}
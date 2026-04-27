<?php
/**
 * db.php — Conexão PDO MySQL para Rack Manager
 * Rack Manager DCIM — TrustIT
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'rack_manager');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode([
                'error'   => true,
                'message' => 'Falha na conexão com banco de dados: ' . $e->getMessage()
            ]));
        }
    }

    return $pdo;
}

/**
 * Executa uma query preparada e retorna todos os resultados.
 */
function dbQuery(string $sql, array $params = []): array {
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Executa uma query preparada e retorna a primeira linha.
 */
function dbQueryOne(string $sql, array $params = []): ?array {
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch();
    return $result !== false ? $result : null;
}

/**
 * Executa INSERT/UPDATE/DELETE e retorna linhas afetadas.
 */
function dbExecute(string $sql, array $params = []): int {
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

/**
 * Retorna o último ID inserido.
 */
function dbLastInsertId(): string {
    return getDB()->lastInsertId();
}

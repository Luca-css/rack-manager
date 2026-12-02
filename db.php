<?php
/**
 * db.php — Conexão PDO MySQL para o Rack Manager.
 *
 * As credenciais vêm exclusivamente de variáveis de ambiente
 * (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, DB_CHARSET) ou de um
 * arquivo `.env` local não versionado. Veja `.env.example`.
 */

require_once __DIR__ . '/bootstrap.php';

use LucaCss\RackManager\DbConfig;

function getDB(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $config = DbConfig::fromEnvironment();

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        // Exceções de conexão são propagadas para quem chamou; cada página
        // registra o detalhe no log e exibe uma mensagem genérica ao usuário.
        $pdo = new PDO($config->dsn(), $config->user, $config->pass, $options);
    }

    return $pdo;
}

/**
 * Registra o erro no log do servidor e devolve uma mensagem genérica,
 * evitando expor detalhes internos (host, usuário, SQL) ao cliente.
 */
function dbErrorMessage(Throwable $e, string $context = 'Erro ao consultar o banco de dados'): string {
    error_log(sprintf('[rack-manager] %s: %s', $context, $e->getMessage()));
    return $context . '. Verifique a configuração e os logs do servidor.';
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

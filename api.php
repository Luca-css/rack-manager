<?php
/**
 * api.php — REST API do Rack Manager
 * Content-Type: application/json
 */

require_once __DIR__ . '/db.php';

use LucaCss\RackManager\Validator;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// CORS: por padrão a API atende apenas a própria origem (a interface web).
// Para liberar outra origem explicitamente, defina APP_CORS_ORIGIN.
$corsOrigin = getenv('APP_CORS_ORIGIN') ?: '';
if ($corsOrigin !== '') {
    header('Access-Control-Allow-Origin: ' . $corsOrigin);
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Vary: Origin');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_GET['action'] ?? '');

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Requisições de escrita precisam ser JSON: isso força o preflight CORS em
// navegadores e impede CSRF via formulários HTML ou "simple requests".
if ($method === 'POST') {
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_starts_with($contentType, 'application/json')) {
        json_error('Content-Type deve ser application/json.', 415);
    }
}

try {
    switch ($action) {

        // ---- GET /api.php?action=racks --------------------------------
        case 'racks':
            if ($method !== 'GET') { methodNotAllowed(); }

            $racks = dbQuery("
                SELECT r.*,
                       COUNT(a.id)                                         AS total_ativos,
                       COALESCE(SUM(a.altura_u), 0)                        AS slots_ocupados,
                       (r.capacidade_u - COALESCE(SUM(a.altura_u), 0))    AS slots_livres,
                       ROUND(COALESCE(SUM(a.altura_u), 0) / r.capacidade_u * 100, 1) AS ocupacao_pct
                FROM racks r
                LEFT JOIN ativos a ON a.rack_id = r.id AND a.status != 'descomissionado'
                GROUP BY r.id
                ORDER BY r.sala, r.fila, r.posicao
            ");

            json_ok($racks);
            break;

        // ---- GET /api.php?action=assets[&rack_id=X] -------------------
        case 'assets':
            if ($method !== 'GET') { methodNotAllowed(); }

            if (!empty($_GET['rack_id'])) {
                $rack_id = (int) $_GET['rack_id'];
                $assets  = dbQuery(
                    "SELECT a.*, r.nome AS rack_nome
                     FROM ativos a
                     JOIN racks r ON r.id = a.rack_id
                     WHERE a.rack_id = ?
                     ORDER BY a.posicao_u",
                    [$rack_id]
                );
            } else {
                $assets = dbQuery("
                    SELECT a.*, r.nome AS rack_nome
                    FROM ativos a
                    JOIN racks r ON r.id = a.rack_id
                    ORDER BY r.nome, a.posicao_u
                ");
            }

            json_ok($assets);
            break;

        // ---- POST /api.php?action=add_asset ---------------------------
        case 'add_asset':
            if ($method !== 'POST') { methodNotAllowed(); }

            $data = json_input();
            validateOrFail(Validator::validateAsset($data));
            $a = Validator::normalizeAsset($data);

            dbExecute("
                INSERT INTO ativos
                    (rack_id, hostname, tipo, fabricante, modelo, numero_serie,
                     posicao_u, altura_u, ip_gerencia, status, observacoes)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)
            ", array_values($a));

            $id = (int) dbLastInsertId();
            $asset = dbQueryOne("SELECT * FROM ativos WHERE id = ?", [$id]);
            json_ok($asset, 'Ativo criado com sucesso.', 201);
            break;

        // ---- POST /api.php?action=update_asset ------------------------
        case 'update_asset':
            if ($method !== 'POST') { methodNotAllowed(); }

            $data = json_input();

            if (!Validator::isPositiveInt($data['id'] ?? null)) {
                json_error('Campo "id" é obrigatório.', 400);
            }

            validateOrFail(Validator::validateAsset($data));
            $a = Validator::normalizeAsset($data);

            // rowCount() do MySQL é 0 quando nada muda; checa a existência antes.
            if (!dbQueryOne("SELECT id FROM ativos WHERE id = ?", [(int) $data['id']])) {
                json_error('Ativo não encontrado.', 404);
            }

            dbExecute("
                UPDATE ativos
                SET rack_id      = ?,
                    hostname     = ?,
                    tipo         = ?,
                    fabricante   = ?,
                    modelo       = ?,
                    numero_serie = ?,
                    posicao_u    = ?,
                    altura_u     = ?,
                    ip_gerencia  = ?,
                    status       = ?,
                    observacoes  = ?
                WHERE id = ?
            ", [...array_values($a), (int) $data['id']]);

            $asset = dbQueryOne("SELECT * FROM ativos WHERE id = ?", [(int) $data['id']]);
            json_ok($asset, 'Ativo atualizado com sucesso.');
            break;

        // ---- POST /api.php?action=delete_asset ------------------------
        case 'delete_asset':
            if ($method !== 'POST') { methodNotAllowed(); }

            $data = json_input();
            if (!Validator::isPositiveInt($data['id'] ?? null)) { json_error('Campo "id" é obrigatório.', 400); }

            $rows = dbExecute("DELETE FROM ativos WHERE id = ?", [(int) $data['id']]);
            if ($rows === 0) {
                json_error('Ativo não encontrado.', 404);
            }

            json_ok(null, 'Ativo removido com sucesso.');
            break;

        // ---- GET /api.php?action=stats --------------------------------
        case 'stats':
            if ($method !== 'GET') { methodNotAllowed(); }

            $stats = dbQueryOne("
                SELECT
                    (SELECT COUNT(*) FROM racks)   AS total_racks,
                    (SELECT COUNT(*) FROM ativos WHERE status != 'descomissionado') AS total_ativos,
                    (SELECT COUNT(*) FROM ativos WHERE status = 'ativo')            AS total_ativos_ok,
                    (SELECT COUNT(*) FROM ativos WHERE status = 'manutencao')       AS total_manutencao,
                    (SELECT COUNT(*) FROM ativos WHERE status = 'descomissionado')  AS total_descomissionado,
                    (SELECT COALESCE(SUM(altura_u),0) FROM ativos WHERE status != 'descomissionado') AS slots_ocupados,
                    (SELECT COALESCE(SUM(capacidade_u),0) FROM racks)               AS slots_totais
            ");

            $stats['slots_livres']  = (int)$stats['slots_totais'] - (int)$stats['slots_ocupados'];
            $stats['ocupacao_pct']  = $stats['slots_totais'] > 0
                ? round($stats['slots_ocupados'] / $stats['slots_totais'] * 100, 1)
                : 0;

            // Últimos 5 ativos adicionados
            $stats['ultimos_ativos'] = dbQuery("
                SELECT a.id, a.hostname, a.tipo, a.status, a.criado_em, r.nome AS rack_nome
                FROM ativos a JOIN racks r ON r.id = a.rack_id
                ORDER BY a.criado_em DESC LIMIT 5
            ");

            json_ok($stats);
            break;

        // ---- GET /api.php?action=cables[&rack_id=X] -------------------
        case 'cables':
            if ($method !== 'GET') { methodNotAllowed(); }

            if (!empty($_GET['rack_id'])) {
                $rack_id = (int) $_GET['rack_id'];
                $cables  = dbQuery("
                    SELECT c.*,
                           ao.hostname AS origem_hostname,
                           ad.hostname AS destino_hostname
                    FROM cabos c
                    JOIN ativos ao ON ao.id = c.origem_ativo_id
                    JOIN ativos ad ON ad.id = c.destino_ativo_id
                    WHERE ao.rack_id = ? OR ad.rack_id = ?
                    ORDER BY c.id
                ", [$rack_id, $rack_id]);
            } else {
                $cables = dbQuery("
                    SELECT c.*,
                           ao.hostname AS origem_hostname,
                           ad.hostname AS destino_hostname
                    FROM cabos c
                    JOIN ativos ao ON ao.id = c.origem_ativo_id
                    JOIN ativos ad ON ad.id = c.destino_ativo_id
                    ORDER BY c.id
                ");
            }

            json_ok($cables);
            break;

        // ---- POST /api.php?action=add_rack -----------------------------
        case 'add_rack':
            if ($method !== 'POST') { methodNotAllowed(); }

            $data = json_input();
            validateOrFail(Validator::validateRack($data));
            $r = Validator::normalizeRack($data);

            dbExecute("
                INSERT INTO racks (nome, localizacao, sala, fila, posicao, capacidade_u, descricao)
                VALUES (?,?,?,?,?,?,?)
            ", array_values($r));

            $rack = dbQueryOne("SELECT * FROM racks WHERE id = ?", [(int) dbLastInsertId()]);
            json_ok($rack, 'Rack criado com sucesso.', 201);
            break;

        // ---- POST /api.php?action=update_rack --------------------------
        case 'update_rack':
            if ($method !== 'POST') { methodNotAllowed(); }

            $data = json_input();
            if (!Validator::isPositiveInt($data['id'] ?? null)) {
                json_error('Campo "id" é obrigatório.', 400);
            }
            validateOrFail(Validator::validateRack($data));
            $r = Validator::normalizeRack($data);

            if (!dbQueryOne("SELECT id FROM racks WHERE id = ?", [(int) $data['id']])) {
                json_error('Rack não encontrado.', 404);
            }

            dbExecute("
                UPDATE racks
                SET nome = ?, localizacao = ?, sala = ?, fila = ?, posicao = ?, capacidade_u = ?, descricao = ?
                WHERE id = ?
            ", [...array_values($r), (int) $data['id']]);

            $rack = dbQueryOne("SELECT * FROM racks WHERE id = ?", [(int) $data['id']]);
            json_ok($rack, 'Rack atualizado com sucesso.');
            break;

        // ---- POST /api.php?action=add_cable ----------------------------
        case 'add_cable':
            if ($method !== 'POST') { methodNotAllowed(); }

            $data = json_input();
            validateOrFail(Validator::validateCable($data));
            $c = Validator::normalizeCable($data);

            dbExecute("
                INSERT INTO cabos
                    (origem_ativo_id, origem_porta, destino_ativo_id, destino_porta, tipo_cabo, comprimento_m, cor)
                VALUES (?,?,?,?,?,?,?)
            ", array_values($c));

            $cable = dbQueryOne("SELECT * FROM cabos WHERE id = ?", [(int) dbLastInsertId()]);
            json_ok($cable, 'Cabo registrado com sucesso.', 201);
            break;

        // ---- POST /api.php?action=delete_cable -------------------------
        case 'delete_cable':
            if ($method !== 'POST') { methodNotAllowed(); }

            $data = json_input();
            if (!Validator::isPositiveInt($data['id'] ?? null)) { json_error('Campo "id" é obrigatório.', 400); }

            $rows = dbExecute("DELETE FROM cabos WHERE id = ?", [(int) $data['id']]);
            if ($rows === 0) {
                json_error('Cabo não encontrado.', 404);
            }

            json_ok(null, 'Cabo removido com sucesso.');
            break;

        default:
            json_error('Ação desconhecida.', 400);
    }
} catch (PDOException $e) {
    json_error(dbErrorMessage($e, 'Erro de banco de dados'), 500);
} catch (Throwable $e) {
    error_log('[rack-manager] Erro interno: ' . $e->getMessage());
    json_error('Erro interno do servidor.', 500);
}

// ================================================================
// HELPERS
// ================================================================

function json_ok(mixed $data, string $message = 'OK', int $code = 200): never {
    http_response_code($code);
    echo json_encode(['success' => true, 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function json_error(string $message, int $code = 400): never {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $message, 'data' => null], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function methodNotAllowed(): never {
    json_error('Método HTTP não permitido para esta ação.', 405);
}

function json_input(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        json_error('JSON inválido no corpo da requisição.', 400);
    }
    return $decoded;
}

function validateOrFail(?string $error): void {
    if ($error !== null) {
        json_error($error, 422);
    }
}

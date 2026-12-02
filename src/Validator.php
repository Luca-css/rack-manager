<?php

declare(strict_types=1);

namespace LucaCss\RackManager;

/**
 * Validação e normalização da entrada da API, alinhadas ao schema.sql.
 * Os métodos validate* retornam null quando válido ou a mensagem de erro.
 */
final class Validator
{
    public const TIPOS = ['servidor', 'switch', 'pdu', 'patch_panel', 'firewall', 'storage', 'kvm', 'outro'];

    public const STATUS = ['ativo', 'manutencao', 'descomissionado', 'reservado'];

    public const TIPOS_CABO = [
        'ethernet_cat5e', 'ethernet_cat6', 'ethernet_cat6a', 'fibra_om3', 'fibra_om4',
        'fibra_os2', 'dac', 'power', 'console', 'outro',
    ];

    /** Limite de colunas TINYINT UNSIGNED no schema. */
    private const MAX_U = 255;

    public static function isPositiveInt(mixed $value): bool
    {
        if (is_int($value)) {
            return $value > 0;
        }
        return is_string($value) && preg_match('/^[1-9][0-9]*$/', trim($value)) === 1;
    }

    private static function inRange(mixed $value, int $min, int $max): bool
    {
        return self::isPositiveInt($value) && (int) $value >= $min && (int) $value <= $max;
    }

    /** @param array<string, mixed> $data */
    public static function validateAsset(array $data): ?string
    {
        if (!is_string($data['hostname'] ?? null) || trim($data['hostname']) === '') {
            return 'Campo "hostname" é obrigatório.';
        }
        if (mb_strlen(trim($data['hostname'])) > 150) {
            return 'Campo "hostname" excede 150 caracteres.';
        }
        if (!self::isPositiveInt($data['rack_id'] ?? null)) {
            return 'Campo "rack_id" é obrigatório e deve ser numérico.';
        }
        if (!empty($data['tipo']) && !in_array($data['tipo'], self::TIPOS, true)) {
            return 'Tipo inválido. Valores aceitos: ' . implode(', ', self::TIPOS);
        }
        if (!empty($data['status']) && !in_array($data['status'], self::STATUS, true)) {
            return 'Status inválido. Valores aceitos: ' . implode(', ', self::STATUS);
        }
        foreach (['posicao_u', 'altura_u'] as $field) {
            if (isset($data[$field]) && $data[$field] !== '' && !self::inRange($data[$field], 1, self::MAX_U)) {
                return sprintf('Campo "%s" deve ser um inteiro entre 1 e %d.', $field, self::MAX_U);
            }
        }
        $ip = trim((string) ($data['ip_gerencia'] ?? ''));
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return 'Campo "ip_gerencia" não é um endereço IP válido.';
        }
        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, int|string>
     */
    public static function normalizeAsset(array $data): array
    {
        $str = static fn (string $k): string => trim((string) ($data[$k] ?? ''));

        return [
            'rack_id'      => (int) $data['rack_id'],
            'hostname'     => $str('hostname'),
            'tipo'         => $str('tipo') !== '' ? $str('tipo') : 'servidor',
            'fabricante'   => $str('fabricante'),
            'modelo'       => $str('modelo'),
            'numero_serie' => $str('numero_serie'),
            'posicao_u'    => (int) (($data['posicao_u'] ?? '') !== '' ? $data['posicao_u'] : 1),
            'altura_u'     => (int) (($data['altura_u'] ?? '') !== '' ? $data['altura_u'] : 1),
            'ip_gerencia'  => $str('ip_gerencia'),
            'status'       => $str('status') !== '' ? $str('status') : 'ativo',
            'observacoes'  => $str('observacoes'),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function validateRack(array $data): ?string
    {
        if (!is_string($data['nome'] ?? null) || trim($data['nome']) === '') {
            return 'Campo "nome" é obrigatório.';
        }
        if (mb_strlen(trim($data['nome'])) > 100) {
            return 'Campo "nome" excede 100 caracteres.';
        }
        if (!is_string($data['sala'] ?? null) || trim($data['sala']) === '') {
            return 'Campo "sala" é obrigatório.';
        }
        if (isset($data['capacidade_u']) && $data['capacidade_u'] !== '' && !self::inRange($data['capacidade_u'], 1, self::MAX_U)) {
            return sprintf('Campo "capacidade_u" deve ser um inteiro entre 1 e %d.', self::MAX_U);
        }
        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, int|string>
     */
    public static function normalizeRack(array $data): array
    {
        $str = static fn (string $k): string => trim((string) ($data[$k] ?? ''));

        return [
            'nome'         => $str('nome'),
            'localizacao'  => $str('localizacao'),
            'sala'         => $str('sala'),
            'fila'         => $str('fila'),
            'posicao'      => $str('posicao'),
            'capacidade_u' => (int) (($data['capacidade_u'] ?? '') !== '' ? $data['capacidade_u'] : 42),
            'descricao'    => $str('descricao'),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function validateCable(array $data): ?string
    {
        if (!self::isPositiveInt($data['origem_ativo_id'] ?? null)) {
            return 'Campo "origem_ativo_id" é obrigatório.';
        }
        if (!self::isPositiveInt($data['destino_ativo_id'] ?? null)) {
            return 'Campo "destino_ativo_id" é obrigatório.';
        }
        if ((int) $data['origem_ativo_id'] === (int) $data['destino_ativo_id']) {
            return 'Origem e destino devem ser ativos diferentes.';
        }
        if (!empty($data['tipo_cabo']) && !in_array($data['tipo_cabo'], self::TIPOS_CABO, true)) {
            return 'Tipo de cabo inválido. Valores aceitos: ' . implode(', ', self::TIPOS_CABO);
        }
        $len = $data['comprimento_m'] ?? '';
        if ($len !== '' && $len !== null && (!is_numeric($len) || (float) $len < 0 || (float) $len > 9999.99)) {
            return 'Campo "comprimento_m" deve ser um número entre 0 e 9999.99.';
        }
        if (isset($data['cor']) && !preg_match('/^[a-z]{0,30}$/', (string) $data['cor'])) {
            return 'Campo "cor" inválido.';
        }
        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, int|float|string|null>
     */
    public static function normalizeCable(array $data): array
    {
        $len = $data['comprimento_m'] ?? '';

        return [
            'origem_ativo_id'  => (int) $data['origem_ativo_id'],
            'origem_porta'     => trim((string) ($data['origem_porta'] ?? '')),
            'destino_ativo_id' => (int) $data['destino_ativo_id'],
            'destino_porta'    => trim((string) ($data['destino_porta'] ?? '')),
            'tipo_cabo'        => !empty($data['tipo_cabo']) ? (string) $data['tipo_cabo'] : 'ethernet_cat6',
            'comprimento_m'    => ($len === '' || $len === null) ? null : round((float) $len, 2),
            'cor'              => !empty($data['cor']) ? (string) $data['cor'] : 'azul',
        ];
    }
}

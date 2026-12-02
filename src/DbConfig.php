<?php

declare(strict_types=1);

namespace LucaCss\RackManager;

/**
 * Configuração de conexão MySQL lida exclusivamente de variáveis de ambiente.
 */
final class DbConfig
{
    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $name,
        public readonly string $user,
        public readonly string $pass,
        public readonly string $charset,
    ) {
    }

    /**
     * @param array<string, string|false> $env mapa de variáveis (ex.: getenv())
     */
    public static function fromArray(array $env): self
    {
        $get = static fn (string $k, string $d): string =>
            (isset($env[$k]) && $env[$k] !== false && $env[$k] !== '') ? (string) $env[$k] : $d;

        $port = (int) $get('DB_PORT', '3306');

        return new self(
            host: $get('DB_HOST', 'localhost'),
            port: ($port > 0 && $port <= 65535) ? $port : 3306,
            name: $get('DB_NAME', 'rack_manager'),
            user: $get('DB_USER', 'rack_manager'),
            pass: isset($env['DB_PASS']) && $env['DB_PASS'] !== false ? (string) $env['DB_PASS'] : '',
            charset: $get('DB_CHARSET', 'utf8mb4'),
        );
    }

    public static function fromEnvironment(): self
    {
        $keys = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET'];
        $env  = [];
        foreach ($keys as $k) {
            $env[$k] = getenv($k);
        }
        return self::fromArray($env);
    }

    public function dsn(): string
    {
        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->host,
            $this->port,
            $this->name,
            $this->charset
        );
    }
}

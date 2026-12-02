<?php

declare(strict_types=1);

namespace LucaCss\RackManager;

/**
 * Leitura de configuração via variáveis de ambiente, com suporte opcional a
 * um arquivo `.env` local (que nunca deve ser versionado).
 */
final class Env
{
    /**
     * Interpreta o conteúdo de um arquivo .env (KEY=VALUE por linha).
     * Linhas vazias e comentários (#) são ignorados; aspas simples ou duplas
     * ao redor do valor são removidas.
     *
     * @return array<string, string>
     */
    public static function parse(string $contents): array
    {
        $vars = [];
        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key   = trim($key);
            $value = trim($value);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $len = strlen($value);
            if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            $vars[$key] = $value;
        }
        return $vars;
    }

    /**
     * Carrega um arquivo .env para o ambiente do processo sem sobrescrever
     * variáveis já definidas pelo servidor/sistema.
     */
    public static function load(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        foreach (self::parse((string) file_get_contents($path)) as $key => $value) {
            if (getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
            }
        }
    }

    /**
     * Retorna a variável de ambiente ou o valor padrão quando ausente.
     */
    public static function get(string $key, string $default = ''): string
    {
        $value = getenv($key);
        return ($value === false) ? $default : $value;
    }
}

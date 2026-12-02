<?php

declare(strict_types=1);

namespace LucaCss\RackManager;

/**
 * Helpers de saída HTML com escape consistente.
 */
final class Html
{
    /** Classes CSS de badge por tipo de ativo (ver style.css). */
    private const TIPO_CLASSES = [
        'servidor'    => 'servidor',
        'switch'      => 'switch',
        'pdu'         => 'pdu',
        'patch_panel' => 'patch-panel',
        'firewall'    => 'firewall',
        'storage'     => 'storage',
        'kvm'         => 'kvm',
        'outro'       => 'outro',
    ];

    /**
     * Escapa qualquer valor para uso em conteúdo ou atributo HTML.
     */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Serializa um valor como literal JavaScript seguro para ser colocado
     * dentro de um atributo HTML (ex.: onclick="fn(<?= Html::jsAttr($x) ?>)").
     */
    public static function jsAttr(mixed $value): string
    {
        $json = json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
        return self::e($json);
    }

    /**
     * Serializa um valor como JSON seguro para ser embutido em <script>.
     */
    public static function jsonForScript(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    /** Rótulo legível: "patch_panel" → "patch panel". */
    public static function label(string $value): string
    {
        return str_replace('_', ' ', $value);
    }

    public static function badgeTipo(string $tipo): string
    {
        $cls = self::TIPO_CLASSES[$tipo] ?? 'outro';
        return '<span class="badge badge-' . $cls . '">' . self::e(self::label($tipo)) . '</span>';
    }

    public static function badgeStatus(string $status): string
    {
        $cls = in_array($status, Validator::STATUS, true) ? $status : 'outro';
        return '<span class="badge badge-' . $cls . '">' . self::e(self::label($status)) . '</span>';
    }
}

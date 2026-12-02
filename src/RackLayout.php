<?php

declare(strict_types=1);

namespace LucaCss\RackManager;

/**
 * Cálculos de ocupação de racks (unidades "U").
 */
final class RackLayout
{
    /** Status que não ocupa espaço físico no rack. */
    public const STATUS_LIVRE = 'descomissionado';

    /**
     * Constrói o mapa de slots: [U => null | ['ativo' => ..., 'is_top' => bool, 'height' => int]].
     * Equipamentos com mais de 1U preenchem slots consecutivos; em caso de
     * sobreposição, o primeiro ativo (na ordem recebida) mantém o slot.
     *
     * @param list<array<string, mixed>> $ativos
     * @return array<int, array{ativo: array<string, mixed>, is_top: bool, height: int}|null>
     */
    public static function buildSlotMap(array $ativos, int $capacidade): array
    {
        $slots = [];
        for ($u = 1; $u <= $capacidade; $u++) {
            $slots[$u] = null;
        }
        foreach ($ativos as $a) {
            $start  = (int) ($a['posicao_u'] ?? 0);
            $height = max(1, (int) ($a['altura_u'] ?? 1));
            for ($u = max(1, $start); $u < $start + $height && $u <= $capacidade; $u++) {
                if ($slots[$u] === null) {
                    $slots[$u] = ['ativo' => $a, 'is_top' => ($u === $start), 'height' => $height];
                }
            }
        }
        return $slots;
    }

    /**
     * Soma as unidades ocupadas, ignorando ativos descomissionados.
     *
     * @param list<array<string, mixed>> $ativos
     */
    public static function usedUnits(array $ativos): int
    {
        $total = 0;
        foreach ($ativos as $a) {
            if (($a['status'] ?? '') !== self::STATUS_LIVRE) {
                $total += max(0, (int) ($a['altura_u'] ?? 0));
            }
        }
        return $total;
    }

    /**
     * Percentual de ocupação com uma casa decimal (0 quando capacidade <= 0).
     */
    public static function occupancyPercent(int $used, int $capacity): float
    {
        if ($capacity <= 0) {
            return 0.0;
        }
        return round($used / $capacity * 100, 1);
    }

    /**
     * Classe CSS da barra de progresso: '' (normal), 'warning' (>= 65%), 'danger' (>= 85%).
     */
    public static function fillClass(float $percent): string
    {
        if ($percent >= 85) {
            return 'danger';
        }
        if ($percent >= 65) {
            return 'warning';
        }
        return '';
    }
}

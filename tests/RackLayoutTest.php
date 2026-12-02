<?php

declare(strict_types=1);

namespace LucaCss\RackManager\Tests;

use LucaCss\RackManager\RackLayout;
use PHPUnit\Framework\TestCase;

final class RackLayoutTest extends TestCase
{
    public function testSlotMapFillsMultiUnitEquipment(): void
    {
        $ativos = [
            ['id' => 1, 'hostname' => 'SRV-01', 'posicao_u' => 2, 'altura_u' => 2],
            ['id' => 2, 'hostname' => 'SW-01', 'posicao_u' => 5, 'altura_u' => 1],
        ];

        $slots = RackLayout::buildSlotMap($ativos, 6);

        self::assertCount(6, $slots);
        self::assertNull($slots[1]);
        self::assertTrue($slots[2]['is_top']);
        self::assertSame(2, $slots[2]['height']);
        self::assertFalse($slots[3]['is_top']);
        self::assertSame('SRV-01', $slots[3]['ativo']['hostname']);
        self::assertNull($slots[4]);
        self::assertSame('SW-01', $slots[5]['ativo']['hostname']);
        self::assertNull($slots[6]);
    }

    public function testSlotMapNeverExceedsCapacity(): void
    {
        $slots = RackLayout::buildSlotMap([['posicao_u' => 41, 'altura_u' => 4]], 42);

        self::assertCount(42, $slots);
        self::assertArrayNotHasKey(43, $slots);
        self::assertNotNull($slots[42]);
    }

    public function testSlotMapKeepsFirstAssetOnOverlap(): void
    {
        $slots = RackLayout::buildSlotMap([
            ['hostname' => 'A', 'posicao_u' => 1, 'altura_u' => 2],
            ['hostname' => 'B', 'posicao_u' => 2, 'altura_u' => 1],
        ], 4);

        self::assertSame('A', $slots[2]['ativo']['hostname']);
    }

    public function testUsedUnitsIgnoresDecommissionedAssets(): void
    {
        $ativos = [
            ['altura_u' => 2, 'status' => 'ativo'],
            ['altura_u' => 4, 'status' => 'manutencao'],
            ['altura_u' => 10, 'status' => 'descomissionado'],
            ['altura_u' => 1, 'status' => 'reservado'],
        ];

        self::assertSame(7, RackLayout::usedUnits($ativos));
    }

    public function testOccupancyPercent(): void
    {
        self::assertSame(50.0, RackLayout::occupancyPercent(21, 42));
        self::assertSame(33.3, RackLayout::occupancyPercent(14, 42));
        self::assertSame(0.0, RackLayout::occupancyPercent(10, 0));
    }

    public function testFillClassThresholds(): void
    {
        self::assertSame('', RackLayout::fillClass(64.9));
        self::assertSame('warning', RackLayout::fillClass(65.0));
        self::assertSame('warning', RackLayout::fillClass(84.9));
        self::assertSame('danger', RackLayout::fillClass(85.0));
        self::assertSame('danger', RackLayout::fillClass(120.0));
    }
}

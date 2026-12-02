<?php

declare(strict_types=1);

namespace LucaCss\RackManager\Tests;

use LucaCss\RackManager\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    /** @return array<string, mixed> */
    private function validAsset(): array
    {
        return [
            'rack_id'     => '1',
            'hostname'    => ' SRV-NOVO-01 ',
            'tipo'        => 'servidor',
            'posicao_u'   => '10',
            'altura_u'    => '2',
            'ip_gerencia' => '10.10.1.50',
            'status'      => 'ativo',
        ];
    }

    public function testValidAssetPasses(): void
    {
        self::assertNull(Validator::validateAsset($this->validAsset()));
    }

    public function testAssetRequiresHostnameAndNumericRack(): void
    {
        self::assertStringContainsString('hostname', (string) Validator::validateAsset(['rack_id' => 1, 'hostname' => '   ']));
        self::assertStringContainsString('rack_id', (string) Validator::validateAsset(['hostname' => 'x', 'rack_id' => '1 OR 1=1']));
    }

    public function testAssetRejectsValuesOutsideEnums(): void
    {
        $data = $this->validAsset();
        $data['tipo'] = 'toaster';
        self::assertStringContainsString('Tipo inválido', (string) Validator::validateAsset($data));

        $data = $this->validAsset();
        $data['status'] = "ativo'; DROP TABLE ativos;--";
        self::assertStringContainsString('Status inválido', (string) Validator::validateAsset($data));
    }

    public function testAssetRejectsInvalidIpAndUnitRange(): void
    {
        $data = $this->validAsset();
        $data['ip_gerencia'] = '<script>alert(1)</script>';
        self::assertStringContainsString('ip_gerencia', (string) Validator::validateAsset($data));

        $data = $this->validAsset();
        $data['altura_u'] = '0';
        self::assertStringContainsString('altura_u', (string) Validator::validateAsset($data));

        $data = $this->validAsset();
        $data['posicao_u'] = '256';
        self::assertStringContainsString('posicao_u', (string) Validator::validateAsset($data));
    }

    public function testNormalizeAssetTrimsAndAppliesDefaults(): void
    {
        $a = Validator::normalizeAsset(['rack_id' => '3', 'hostname' => '  FW-01 ']);

        self::assertSame(3, $a['rack_id']);
        self::assertSame('FW-01', $a['hostname']);
        self::assertSame('servidor', $a['tipo']);
        self::assertSame(1, $a['posicao_u']);
        self::assertSame(1, $a['altura_u']);
        self::assertSame('ativo', $a['status']);
        // A ordem das chaves corresponde à ordem das colunas no INSERT/UPDATE.
        self::assertSame(
            ['rack_id', 'hostname', 'tipo', 'fabricante', 'modelo', 'numero_serie',
             'posicao_u', 'altura_u', 'ip_gerencia', 'status', 'observacoes'],
            array_keys($a)
        );
    }

    public function testRackValidationAndNormalization(): void
    {
        self::assertStringContainsString('nome', (string) Validator::validateRack(['sala' => 'A']));
        self::assertStringContainsString('sala', (string) Validator::validateRack(['nome' => 'RACK-A01']));
        self::assertStringContainsString('capacidade_u', (string) Validator::validateRack(['nome' => 'R', 'sala' => 'A', 'capacidade_u' => '-1']));
        self::assertNull(Validator::validateRack(['nome' => 'RACK-A01', 'sala' => 'Sala A', 'capacidade_u' => '42']));

        $r = Validator::normalizeRack(['nome' => ' RACK-C01 ', 'sala' => 'Sala C']);
        self::assertSame('RACK-C01', $r['nome']);
        self::assertSame(42, $r['capacidade_u']);
    }

    public function testCableValidation(): void
    {
        $ok = ['origem_ativo_id' => '1', 'destino_ativo_id' => '8', 'tipo_cabo' => 'fibra_om3', 'comprimento_m' => '2.5', 'cor' => 'azul'];
        self::assertNull(Validator::validateCable($ok));

        self::assertStringContainsString('diferentes', (string) Validator::validateCable(['origem_ativo_id' => '1', 'destino_ativo_id' => '1']));
        self::assertStringContainsString('Tipo de cabo', (string) Validator::validateCable(['tipo_cabo' => 'cobre'] + $ok));
        self::assertStringContainsString('comprimento_m', (string) Validator::validateCable(['comprimento_m' => '-3'] + $ok));
        self::assertStringContainsString('cor', (string) Validator::validateCable(['cor' => 'azul" onmouseover="x'] + $ok));

        $c = Validator::normalizeCable(['origem_ativo_id' => '1', 'destino_ativo_id' => '2', 'comprimento_m' => '']);
        self::assertNull($c['comprimento_m']);
        self::assertSame('ethernet_cat6', $c['tipo_cabo']);
        self::assertSame('azul', $c['cor']);
    }
}

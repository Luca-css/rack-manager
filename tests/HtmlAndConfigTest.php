<?php

declare(strict_types=1);

namespace LucaCss\RackManager\Tests;

use LucaCss\RackManager\DbConfig;
use LucaCss\RackManager\Env;
use LucaCss\RackManager\Html;
use PHPUnit\Framework\TestCase;

final class HtmlAndConfigTest extends TestCase
{
    public function testEscapeNeutralizesHtmlAndQuotes(): void
    {
        self::assertSame('&lt;img src=x onerror=&quot;alert(1)&quot;&gt;', Html::e('<img src=x onerror="alert(1)">'));
        self::assertSame('O&#039;Brien', Html::e("O'Brien"));
        self::assertSame('', Html::e(null));
    }

    public function testJsAttrCannotBreakOutOfAttributeOrString(): void
    {
        $payload = "x'); alert(document.cookie); //\"<b>";
        $out = Html::jsAttr($payload);

        self::assertStringNotContainsString("'", $out);
        self::assertStringNotContainsString('"', $out);
        self::assertStringNotContainsString('<', $out);
        // Após o navegador decodificar o atributo, o JS recebe o literal JSON original.
        self::assertSame($payload, json_decode(html_entity_decode($out, ENT_QUOTES | ENT_HTML5), true));
    }

    public function testBadgesUseKnownClassesOnly(): void
    {
        self::assertSame('<span class="badge badge-patch-panel">patch panel</span>', Html::badgeTipo('patch_panel'));
        self::assertStringContainsString('badge-outro', Html::badgeTipo('desconhecido'));
        self::assertStringContainsString('badge-manutencao', Html::badgeStatus('manutencao'));

        $evil = Html::badgeStatus('x" onclick="alert(1)');
        self::assertStringContainsString('class="badge badge-outro"', $evil);
        self::assertStringNotContainsString('onclick="', $evil);
    }

    public function testEnvParserHandlesCommentsAndQuotes(): void
    {
        $vars = Env::parse("# comentário\nDB_HOST=db.local\n\nDB_PASS=\"s3nh@ com espaço\"\nINVALID LINE\n1BAD=x\nDB_NAME='rack'\n");

        self::assertSame(['DB_HOST' => 'db.local', 'DB_PASS' => 's3nh@ com espaço', 'DB_NAME' => 'rack'], $vars);
    }

    public function testDbConfigDefaultsDoNotUseRootUser(): void
    {
        $cfg = DbConfig::fromArray([]);

        self::assertSame('localhost', $cfg->host);
        self::assertSame('rack_manager', $cfg->user);
        self::assertNotSame('root', $cfg->user);
        self::assertSame('', $cfg->pass);
        self::assertSame('mysql:host=localhost;port=3306;dbname=rack_manager;charset=utf8mb4', $cfg->dsn());
    }

    public function testDbConfigReadsEnvironmentValues(): void
    {
        $cfg = DbConfig::fromArray([
            'DB_HOST' => '10.0.0.5', 'DB_PORT' => '3307', 'DB_NAME' => 'dcim',
            'DB_USER' => 'app', 'DB_PASS' => 'secret', 'DB_CHARSET' => false,
        ]);

        self::assertSame('mysql:host=10.0.0.5;port=3307;dbname=dcim;charset=utf8mb4', $cfg->dsn());
        self::assertSame('app', $cfg->user);
        self::assertSame('secret', $cfg->pass);
        self::assertSame(3306, DbConfig::fromArray(['DB_PORT' => '99999'])->port);
    }
}

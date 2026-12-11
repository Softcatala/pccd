<?php

/**
 * This file is part of PCCD.
 *
 * (c) Pere Orga Esteve <pere@orga.cat>
 * (c) Víctor Pàmies i Riudor <vpamies@gmail.com>
 *
 * This source file is subject to the AGPL license that is bundled with this
 * source code in the file LICENSE.
 */

namespace PCCD;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** @internal */
#[CoversNothing]
final class RequestBodyLimitMatchTest extends TestCase
{
    private const int EXPECTED_LIMIT_BYTES = 1024;

    #[DataProvider('provideRequestBodyLimitCases')]
    public function testRequestBodyLimit(string $file, string $pattern): void
    {
        $content = file_get_contents(__DIR__ . '/../../.docker/' . $file);
        self::assertIsString($content, "Could not read {$file}");
        self::assertSame(1, preg_match($pattern, $content, $matches), "Could not find the request body limit in {$file}");

        $limit = ini_parse_quantity(rtrim($matches[1], 'bB'));
        self::assertSame(self::EXPECTED_LIMIT_BYTES, $limit, "Unexpected request body limit in {$file}");
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideRequestBodyLimitCases(): iterable
    {
        yield 'Apache' => ['apache/vhost.conf', '/^\s*LimitRequestBody\s+(\S+)\s*$/m'];

        yield 'FrankenPHP' => ['frankenphp/Caddyfile', '/request_body\s*\{[^}]*\bmax_size\s+(\S+)/s'];

        yield 'Nginx' => ['nginx/default.conf', '/^\s*client_max_body_size\s+(\S+);/m'];

        yield 'PHP post_max_size' => ['php/custom.ini', '/^\s*post_max_size\s*=\s*(\S+)/m'];
    }
}

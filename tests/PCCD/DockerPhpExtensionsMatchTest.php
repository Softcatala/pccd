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

use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
final class DockerPhpExtensionsMatchTest extends TestCase
{
    public function testPhpExtensionsMatch(): void
    {
        $devDockerfile = file_get_contents(__DIR__ . '/../../.docker/dev.Dockerfile');
        $frankenphpDockerfile = file_get_contents(__DIR__ . '/../../.docker/frankenphp.Dockerfile');

        preg_match('/install-php-extensions ([a-z0-9_ ]+)/', $devDockerfile, $devMatches);
        preg_match('/install-php-extensions ([a-z0-9_ ]+)/', $frankenphpDockerfile, $frankenphpMatches);

        $devExtensions = preg_split('/\s+/', trim($devMatches[1]));
        $frankenphpExtensions = preg_split('/\s+/', trim($frankenphpMatches[1]));

        self::assertSame($devExtensions, $frankenphpExtensions, 'Development and FrankenPHP Dockerfiles should install the same PHP extensions');
    }
}

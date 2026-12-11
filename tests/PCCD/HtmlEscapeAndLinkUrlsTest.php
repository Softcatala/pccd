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
final class HtmlEscapeAndLinkUrlsTest extends TestCase
{
    #[DataProvider('provideHtmlEscapeAndLinkUrlsCases')]
    public function testHtmlEscapeAndLinkUrls(string $text, string $expected): void
    {
        require_once __DIR__ . '/../../src/common.php';

        self::assertSame($expected, html_escape_and_link_urls($text));
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideHtmlEscapeAndLinkUrlsCases(): iterable
    {
        yield 'HTTPS URL' => [
            'Check out https://www.example.com for more information.',
            'Check out <a class="external" target="_blank" rel="noopener" href="https://www.example.com">https://www.example.com</a> for more information.',
        ];

        yield 'HTML entities' => [
            '<b>This is bold text</b> and this is a URL: https://www.example.com',
            '&lt;b&gt;This is bold text&lt;/b&gt; and this is a URL: <a class="external" target="_blank" rel="noopener" href="https://www.example.com">https://www.example.com</a>',
        ];

        yield 'Plain text' => [
            'This is just plain text without any links.',
            'This is just plain text without any links.',
        ];

        yield 'URL without scheme' => [
            'Visit www.example.com for more details.',
            'Visit www.example.com for more details.',
        ];

        yield 'HTTP URL' => [
            'http://www.exemple.cat/',
            '<a class="external" target="_blank" rel="noopener" href="http://www.exemple.cat/">http://www.exemple.cat/</a>',
        ];

        yield 'Tilde in URL' => [
            'https://usuaris.tinet.cat/~netol/',
            '<a class="external" target="_blank" rel="noopener" href="https://usuaris.tinet.cat/~netol/">https://usuaris.tinet.cat/~netol/</a>',
        ];

        yield 'Trailing exclamation mark' => [
            'Check https://example.com! Now',
            'Check <a class="external" target="_blank" rel="noopener" href="https://example.com">https://example.com</a>! Now',
        ];

        yield 'Trailing period' => [
            'Check https://example.com. Ok',
            'Check <a class="external" target="_blank" rel="noopener" href="https://example.com">https://example.com</a>. Ok',
        ];

        // ENT_COMPAT is required: with ENT_QUOTES the trailing &#039; entity is
        // partially absorbed into the matched URL.
        yield 'Single-quoted URL' => [
            "Article: 'https://exemple.cat/foo'",
            "Article: '<a class=\"external\" target=\"_blank\" rel=\"noopener\" href=\"https://exemple.cat/foo\">https://exemple.cat/foo</a>'",
        ];

        yield 'Apostrophe in surrounding text' => [
            "l'home va a https://exemple.cat/",
            "l'home va a <a class=\"external\" target=\"_blank\" rel=\"noopener\" href=\"https://exemple.cat/\">https://exemple.cat/</a>",
        ];
    }
}

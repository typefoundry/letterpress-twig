<?php

namespace Typefoundry\Letterpress\Twig\Tests\Highlight;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Highlight\CodeHighlighter;

final class CodeHighlighterTest extends TestCase
{
    public function testTwig(): void
    {
        $html = CodeHighlighter::highlight('<twig:Button :href="url(\'home\')" class="x">{{ name|upper }}</twig:Button>{# note #}', 'twig');

        self::assertStringContainsString('<span class="t-tag">twig:Button</span>', $html);
        self::assertStringContainsString('<span class="t-attr">:href</span>', $html);
        self::assertStringContainsString('<span class="t-fn">url</span>', $html);
        self::assertStringContainsString('<span class="t-attr">class</span>', $html);
        self::assertStringContainsString('<span class="t-str">&quot;x&quot;</span>', $html);
        self::assertStringContainsString('<span class="t-fn">upper</span>', $html);
        self::assertStringContainsString('<span class="t-comment">{# note #}</span>', $html);
    }

    public function testPhp(): void
    {
        $html = CodeHighlighter::highlight("#[AsEmail(template: 'a.twig')]\nfinal class A { public string \$name = 'x'; } // done", 'php');

        self::assertStringContainsString('<span class="t-attr-php">#[AsEmail</span>', $html);
        self::assertStringContainsString('<span class="t-kw">final</span>', $html);
        self::assertStringContainsString('<span class="t-var">$name</span>', $html);
        self::assertStringContainsString('<span class="t-comment">// done</span>', $html);
    }

    public function testInlineColorsForAnEmail(): void
    {
        $html = CodeHighlighter::inline('final class A {} // x', 'php', 'dark');

        self::assertStringContainsString('<span style="color: #ff7b72;">final</span>', $html);
        self::assertStringContainsString('<span style="color: #8b949e; font-style: italic;">// x</span>', $html);
        self::assertStringNotContainsString('class="t-', $html);
    }

    public function testCodeBlock(): void
    {
        $renderer = \Typefoundry\Letterpress\Twig\EmailRendererBuilder::create()->build();
        $html = $renderer->renderString('<twig:Code code="return $a;" language="php" />')->html;

        self::assertStringContainsString('bgcolor="#f6f8fa"', $html);
        self::assertStringContainsString('<span style="color: #cf222e;">return</span>', $html);
        self::assertStringContainsString('<pre class="lp-code-block"', $renderer->renderString('<twig:Code code="x" />')->html);
    }

    public function testUnknownLanguageIsEscaped(): void
    {
        self::assertSame('&lt;b&gt;', CodeHighlighter::highlight('<b>', 'text'));
    }
}

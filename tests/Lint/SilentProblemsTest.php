<?php

namespace Typefoundry\Letterpress\Twig\Tests\Lint;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * What was silent or fatal: an @import the inliner drops, a component without its address, a fragment without
 * the preview text.
 */
final class SilentProblemsTest extends TestCase
{
    public function testImportDroppedByTheInliner(): void
    {
        $rendered = $this->render("<style>@import url('https://fonts.example.com/inter.css'); .a { color: red; }</style><p class=\"a\">x</p>");

        self::assertStringNotContainsString('@import', $rendered->html);
        $warning = $this->find($rendered, '@import is removed');
        self::assertSame(EmailWarning::WARNING, $warning->level);
        self::assertStringContainsString("<style> of the template: @import url('https://fonts.example.com/inter.css')", $warning->hint);
        // Once
        self::assertCount(1, array_filter($rendered->warnings, static fn (EmailWarning $w): bool => str_contains($w->message, '@import')));
    }

    public function testComponentsWithoutTheirAddressWarn(): void
    {
        $rendered = $this->render('<Button>Open</Button><Anchor>Here</Anchor><Img alt="" width="10" />');

        self::assertSame(EmailWarning::WARNING, $this->find($rendered, '<Button> without href')->level);
        self::assertSame(EmailWarning::WARNING, $this->find($rendered, '<Anchor> without href')->level);
        self::assertSame(EmailWarning::WARNING, $this->find($rendered, '<Img> without src')->level);
    }

    public function testPreviewTextOfAFragment(): void
    {
        $fragment = $this->find($this->render('<p>Hi</p>'), 'No preview text');
        self::assertStringContainsString('fragment', $fragment->hint);

        $whole = $this->find($this->render('<Html><Head /><Body><p>Hi</p></Body></Html>'), 'No preview text');
        self::assertStringContainsString('Add <Preview>', $whole->hint);

        $rendered = $this->render('<Html><Head /><Body><Preview>Hello</Preview><p>Hi</p></Body></Html>');
        self::assertSame([], array_filter($rendered->warnings, static fn (EmailWarning $w): bool => str_contains($w->message, 'preview text')));
    }

    private function render(string $template): RenderedEmail
    {
        return EmailRendererBuilder::create()->build()->renderString($template);
    }

    private function find(RenderedEmail $rendered, string $message): EmailWarning
    {
        foreach ($rendered->warnings as $warning) {
            if (str_contains($warning->message, $message)) {
                return $warning;
            }
        }

        self::fail(\sprintf('No warning "%s" in: %s', $message, implode("\n", array_map('strval', $rendered->warnings))));
    }
}

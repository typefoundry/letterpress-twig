<?php

namespace Typefoundry\Letterpress\Twig\Tests\Profile;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Profile\ComponentProfile;
use Typefoundry\Letterpress\Inspection\Profile\RenderProfile;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

final class RenderProfileTest extends TestCase
{
    public function testProfileOfTheComponentsAndTheSteps(): void
    {
        $renderer = EmailRendererBuilder::create()->addTemplatePath(__DIR__.'/templates')->build();

        $profile = $renderer->renderHtmlAndText('email.html.twig', [], TemplateSyntax::NONE)->profile;
        self::assertInstanceOf(RenderProfile::class, $profile);

        self::assertSame('email.html.twig', $profile->template);
        self::assertSame(
            [RenderProfile::STEP_TWIG, RenderProfile::STEP_CSS, RenderProfile::STEP_INLINE, RenderProfile::STEP_TEXT, RenderProfile::STEP_MINIFY, RenderProfile::STEP_LINT],
            array_keys($profile->steps),
        );
        self::assertGreaterThan(0, $profile->duration());

        $components = [];
        foreach ($profile->components as $component) {
            $components[$component->name] = $component;
        }

        // In the order of the first render, each tag counted
        self::assertSame(['Html', 'Head', 'Body', 'Container', 'Text', 'Badge'], array_keys($components));
        self::assertSame(2, $components['Text']->count);
        self::assertSame(2, $components['Badge']->count);
        self::assertSame(8, $profile->componentCount());

        self::assertTrue($components['Text']->builtin);
        self::assertFalse($components['Badge']->builtin);
        self::assertNull($components['Badge']->class);
        self::assertSame('components/Badge.html.twig', $components['Badge']->template);

        // The time of a component includes the components inside it
        self::assertGreaterThanOrEqual($components['Text']->duration, $components['Container']->duration);
        self::assertGreaterThan(0, $components['Badge']->duration);
    }

    public function testEachRenderHasItsOwnProfile(): void
    {
        $renderer = EmailRendererBuilder::create()->addTemplatePath(__DIR__.'/templates')->build();

        $renderer->renderHtmlAndText('email.html.twig', [], TemplateSyntax::NONE);
        $profile = $renderer->renderHtmlAndText('email.html.twig', [], TemplateSyntax::NONE)->profile;

        self::assertInstanceOf(RenderProfile::class, $profile);
        $badge = array_values(array_filter($profile->components, static fn (ComponentProfile $c): bool => 'Badge' === $c->name))[0];
        self::assertSame(2, $badge->count);
    }
}

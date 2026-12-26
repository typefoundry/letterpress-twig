<?php

namespace Typefoundry\Letterpress\Twig\Tests\Cache;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Infrastructure\Cache\RenderCache;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;
use Typefoundry\Letterpress\Inspection\Profile\RenderProfile;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

final class RenderCacheTest extends TestCase
{
    private const TEMPLATE = '<Html><Head /><Body>'
        .'<Container><Text class="text-lg font-bold">Hi [[Name|there]], {{ shop }}</Text>'
        .'<Button href="https://shop.test/[[Code]]">Open</Button></Container>'
        .'</Body></Html>';

    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir().'/letterpress-cache-'.getmypid();
        if (!is_dir(self::$directory)) {
            mkdir(self::$directory);
        }
        file_put_contents(self::$directory.'/promo.html.twig', self::TEMPLATE);
    }

    public function testTheSameOutputOfTwigIsBuiltOnce(): void
    {
        $pool = new ArrayAdapter();
        $first = $this->render($pool, ['shop' => 'Shop']);
        $second = $this->render($pool, ['shop' => 'Shop']);

        self::assertNotNull($first->profile);
        self::assertNotNull($second->profile);
        self::assertArrayHasKey(RenderProfile::STEP_INLINE, $first->profile->steps);
        // From the cache: no inlining, the same e-mail, the substitutions as they are
        self::assertArrayHasKey(RenderProfile::STEP_CACHE, $second->profile->steps);
        self::assertArrayNotHasKey(RenderProfile::STEP_INLINE, $second->profile->steps);
        self::assertSame($first->html, $second->html);
        self::assertSame($first->text, $second->text);
        self::assertStringContainsString('{{Name|there}}', $second->html);
        self::assertStringContainsString('href="https://shop.test/{{Code}}"', $second->html);
        self::assertStringContainsString('font-weight: 700', $second->html);
    }

    public function testOtherDataIsAnotherEmail(): void
    {
        $pool = new ArrayAdapter();
        $this->render($pool, ['shop' => 'Shop']);
        $other = $this->render($pool, ['shop' => 'Other shop']);

        self::assertNotNull($other->profile);
        self::assertArrayNotHasKey(RenderProfile::STEP_CACHE, $other->profile->steps);
        self::assertStringContainsString('Other shop', $other->html);
    }

    public function testHtmlModes(): void
    {
        // substitutions: not the e-mails without a template engine, their data is of each recipient
        $pool = new ArrayAdapter();
        $this->render($pool, ['shop' => 'Shop'], TemplateSyntax::NONE);
        $none = $this->render($pool, ['shop' => 'Shop'], TemplateSyntax::NONE);
        self::assertNotNull($none->profile);
        self::assertArrayNotHasKey(RenderProfile::STEP_CACHE, $none->profile->steps);

        $pool = new ArrayAdapter();
        $this->render($pool, ['shop' => 'Shop'], TemplateSyntax::NONE, RenderCache::HTML_ALL);
        $all = $this->render($pool, ['shop' => 'Shop'], TemplateSyntax::NONE, RenderCache::HTML_ALL);
        self::assertNotNull($all->profile);
        self::assertArrayHasKey(RenderProfile::STEP_CACHE, $all->profile->steps);
    }

    public function testTailwindByTheClasses(): void
    {
        $pool = new ArrayAdapter();
        // Other data, the same classes: the CSS of Tailwind is taken from the pool, the e-mail is built
        $this->render($pool, ['shop' => 'Shop'], TemplateSyntax::NONE, RenderCache::HTML_NONE);
        $keys = array_keys($pool->getValues());
        $other = $this->render($pool, ['shop' => 'Other shop'], TemplateSyntax::NONE, RenderCache::HTML_NONE);

        self::assertCount(1, array_filter($keys, static fn (string $key): bool => str_contains($key, RenderCache::KIND_TAILWIND)));
        self::assertSame($keys, array_keys($pool->getValues()));
        self::assertStringContainsString('font-weight: 700', $other->html);
        self::assertStringContainsString('Other shop', $other->html);
    }

    public function testClasses(): void
    {
        self::assertSame(
            ['b', 'mobile:px-0', 'px-4'],
            TailwindCssProvider::classes('<p class="px-4  b"><span class=\'mobile:px-0 lpph0a1b2c3dx0\'>x</span><i class="b"></i></p>'),
        );
    }

    public function testTheVersionIsInTheKeys(): void
    {
        $pool = new ArrayAdapter();
        $cache = new RenderCache($pool, 'one');
        $cache->get(RenderCache::KIND_HTML, ['a'], static fn (): string => 'built');
        (new RenderCache($pool, 'two'))->get(RenderCache::KIND_HTML, ['a'], static fn (): string => 'again', $hit);

        self::assertFalse($hit);
        self::assertSame('built', $cache->get(RenderCache::KIND_HTML, ['a'], static fn (): string => uniqid('not built '), $hit));
        self::assertTrue($hit);
    }

    public function testUnknownMode(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RenderCache(new ArrayAdapter(), html: 'sometimes');
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(ArrayAdapter $pool, array $context, TemplateSyntax $syntax = TemplateSyntax::SIMPLE, string $html = RenderCache::HTML_SUBSTITUTIONS): RenderedEmail
    {
        return EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))
            ->addTemplatePath(self::$directory)
            ->enableTailwind()
            ->setCache($pool, $html)
            ->build()
            ->renderHtmlAndText('promo.html.twig', $context, $syntax);
    }
}

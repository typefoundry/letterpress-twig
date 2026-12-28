<?php

namespace Typefoundry\Letterpress\Twig\Tests\Component;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\EmailRenderer;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * An e-mail of blocks made by the application, new Digest([new Basket($items)]): {{ block }} prints a component.
 */
final class ComponentObjectTest extends TestCase
{
    private static ?string $directory = null;

    public function testTheBlocksOfEachUser(): void
    {
        $renderer = self::renderer();
        $full = $renderer->renderHtmlAndText(new Digest([new Basket(['Lamp' => 49, 'Book' => 12]), null, new Note('Bye')]));
        $empty = $renderer->renderHtmlAndText(new Digest([null, new Note('Bye')]));

        self::assertStringContainsString('Lamp, Book: 61', $full->html);
        self::assertStringContainsString('Lamp, Book: 61', $full->text);
        self::assertStringContainsString('Bye', $full->html);
        self::assertStringNotContainsString('basket', $empty->html);
        self::assertStringContainsString('Bye', $empty->html);
    }

    public function testAnObjectIsItsTag(): void
    {
        $frame = '<Html><Body><Container class="p-8"><Section class="gap-4 text-white">%s</Section></Container></Body></Html>';
        $renderer = self::renderer();
        $data = ['items' => ['Lamp' => 49], 'a' => new Basket(['Lamp' => 49]), 'b' => new Note('Bye')];

        self::assertSame(
            $renderer->renderString(\sprintf($frame, '<Basket :items="items" /><Note text="Bye" />'), $data)->html,
            $renderer->renderString(\sprintf($frame, '{{ a }}{{ b }}'), $data)->html,
        );
    }

    public function testTheDataAreEscapedAndAreNoSubstitutions(): void
    {
        $html = self::renderer()->render(new Digest([new Note('<b>{{Admin}}</b>')]), [], TemplateSyntax::SIMPLE);

        self::assertStringNotContainsString('<b>', $html);
        self::assertStringNotContainsString('{{Admin}}', $html);
        self::assertStringContainsString('{{UnsubscribeUrl}}', $html);
    }

    public function testAPropOfTheConstructorIsRequired(): void
    {
        $this->expectExceptionMessage('E-mail component "Basket" requires the "items" prop');
        self::renderer()->renderString('<Html><Body><Basket /></Body></Html>');
    }

    public function testAPropOfAWrongType(): void
    {
        $this->expectExceptionMessage('The props of e-mail component "Basket"');
        self::renderer()->renderString('<Html><Body><Basket items="a" /></Body></Html>');
    }

    private static function renderer(): EmailRenderer
    {
        if (null === self::$directory) {
            self::$directory = sys_get_temp_dir().'/letterpress-objects-'.bin2hex(random_bytes(4));
            mkdir(self::$directory.'/components', 0o777, true);
            file_put_contents(self::$directory.'/digest.html.twig', '<Html><Body><Container>{% for block in blocks %}{{ block }}{% endfor %}</Container></Body></Html>');
            file_put_contents(self::$directory.'/components/Basket.html.twig', '<Text class="basket">{{ items|keys|join(", ") }}: {{ this.total }}</Text>');
            file_put_contents(self::$directory.'/components/Note.html.twig', '<Section><Text>{{ text }}</Text><Anchor :href="email_unsubscribe_url()">x</Anchor></Section>');
        }

        // Note is not registered: it is known by its object, as a tag by its template
        return EmailRendererBuilder::create()->addTemplatePath(self::$directory)
            ->addComponent(Basket::class)->enableTailwind()->build();
    }

    public static function tearDownAfterClass(): void
    {
        if (null !== self::$directory) {
            array_map(unlink(...), array_filter([...(glob(self::$directory.'/*') ?: []), ...(glob(self::$directory.'/*/*') ?: []), ...(glob(self::$directory.'/*/*/*') ?: [])], is_file(...)));
        }
    }
}

#[AsEmail(template: 'digest.html.twig')]
final readonly class Digest
{
    /**
     * @param list<object|null> $blocks
     */
    public function __construct(
        public array $blocks,
    ) {
    }
}

#[AsEmailComponent]
final readonly class Basket
{
    /**
     * @param array<string, int> $items
     */
    public function __construct(
        public array $items,
    ) {
    }

    public function getTotal(): int
    {
        return array_sum($this->items);
    }
}

#[AsEmailComponent]
final readonly class Note
{
    public function __construct(
        public string $text,
    ) {
    }
}

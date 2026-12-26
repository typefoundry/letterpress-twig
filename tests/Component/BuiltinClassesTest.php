<?php

namespace Typefoundry\Letterpress\Twig\Tests\Component;

use PHPUnit\Framework\TestCase;
use Twig\Loader\FilesystemLoader;
use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Components\Main\Button;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\BuiltinTemplates;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\Twig\TwigTemplateExists;

#[AsEmailComponent]
final class Total
{
    /** @var list<int> */
    public array $prices = [];

    public function getTotal(): int
    {
        return array_sum($this->prices);
    }
}

final class BuiltinClassesTest extends TestCase
{
    public function testTheBuiltinComponentsAreClasses(): void
    {
        $loader = new FilesystemLoader([__DIR__.'/templates']);
        $registry = new ComponentRegistry([], 'components', BuiltinTemplates::templates(), new TwigTemplateExists($loader), BuiltinComponents::classes());

        self::assertSame(Button::class, $registry->get('Button')->class);
        // Written in PHP: no template
        self::assertSame(BuiltinTemplates::IN_PHP, $registry->get('Button')->template);
        // A template of the application with the name of a built-in component replaces it, class and all
        self::assertNull($registry->get('Hr')->class);
        self::assertSame('components/Hr.html.twig', $registry->get('Hr')->template);
    }

    public function testABuiltinComponentKeepsTheThisOfTheTemplate(): void
    {
        $renderer = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))
            ->addTemplatePath(__DIR__.'/templates')
            ->addComponent(Total::class)
            ->build();

        $html = $renderer->render('email.html.twig', [], TemplateSyntax::NONE);

        // <Column> and <Text> in the template of Total: "this" is still Total
        self::assertStringContainsString('Total: 3', $html);
        self::assertStringContainsString('<p class="my-hr"', $html);
        // A token of the theme for an int|string prop
        self::assertStringContainsString('height: 24px', $html);
    }
}

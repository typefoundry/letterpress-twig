# Letterpress for Twig

[![CI](https://github.com/typefoundry/letterpress-twig/actions/workflows/ci.yml/badge.svg)](https://github.com/typefoundry/letterpress-twig/actions/workflows/ci.yml) [![PHPStan level 6](https://img.shields.io/badge/PHPStan-level%206-brightgreen.svg)](phpstan.dist.neon) [![PHP 8.2 | 8.3 | 8.4](https://img.shields.io/badge/PHP-8.2%20%7C%208.3%20%7C%208.4-777BB4.svg?logo=php&logoColor=white)](composer.json) [![Twig 3.21+](https://img.shields.io/badge/Twig-3.21%2B-bacf29.svg)](composer.json)

> [!WARNING]
> **An independent open source package. Not affiliated with or endorsed by the Twig project.** It is not published
> on Packagist: install it from a local path repository.

HTML e-mails of components in Twig, without a framework: the tags of the components (`<Button>`, `<Section>`),
their look in your CSS, the themes as CSS, the e-mails found among the templates by their syntax. The core is
`typefoundry/letterpress`; Symfony gets `typefoundry/letterpress-bundle`, which is this package with the
configuration, and `typefoundry/letterpress-dev-bundle`, a preview and a profiler panel for dev.

```bash
composer require typefoundry/letterpress-twig
```

```twig
{# templates/welcome.html.twig #}
<Html>
    <Head title="Welcome">
        <Style>
            .card { padding: 32px; background-color: var(--color-surface); border-radius: 12px; gap: 16px; }
            @media (max-width: 600px) { .card { padding: 16px !important; } }
        </Style>
    </Head>
    <Body>
        <Container class="card">
            <Heading>Welcome, {{ name }}!</Heading>
            <Button :href="url" bulletproof>Get started</Button>
        </Container>
    </Body>
</Html>
```

```php
use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Theme\ThemeCss;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

#[AsEmail(template: 'welcome.html.twig')]
final readonly class WelcomeEmail
{
    public function __construct(public string $name, public string $url) {}
}

$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__.'/templates')
    ->setTheme(ThemeCss::theme(__DIR__.'/themes/shop.css'))   // optional: the theme as CSS
    // ->addCssFile(__DIR__.'/templates/css/email.css')        // the CSS of all the e-mails
    // ->enableTailwind()                                     // Tailwind classes: composer require tailwindphp/tailwindphp
    ->setCacheDirectory(__DIR__.'/var/cache/email')
    ->build();

$html = $renderer->render(new WelcomeEmail(name: 'Ann', url: 'https://example.com'));
```

## Resources

- [Components](../letterpress-twig-docs/components.md): every tag, and the CSS it reads
- [Guide](../letterpress-twig-docs/index.md#without-symfony): the builder, themes, your own components, substitutions
- [Examples](examples): eight steps, `php examples/01-hello/render.php`
- [Changelog](CHANGELOG.md)

# 01. Your First Email

The simplest email: a class with data, a template made of built-in components, and the build.

```
01-hello/
├── render.php               builds the email
├── src/
│   └── HelloEmail.php       email class: its data and template
└── templates/
    └── hello.html.twig      email template
```

**Email class** [`src/HelloEmail.php`](src/HelloEmail.php):

```php
#[AsEmail(template: 'hello.html.twig')]
final readonly class HelloEmail
{
    public function __construct(
        public string $name,
        public string $url,
    ) {
    }
}
```

The public properties of the class become template variables. The email has no substitutions
of the mail service: everything is filled in right away.

**Template** [`templates/hello.html.twig`](templates/hello.html.twig) is the email skeleton made of components:

- `<Html>`, `<Head>`, `<Body>` are the document; the email builds without them too, but this is more correct;
- `<Preview>` is the text the email client shows next to the subject;
- `<Container>` is the 600px email column, centered;
- `<Heading>`, `<Text>`, `<Button>` are the content.

`{{ name }}` and `:href="url"` are plain Twig: the values come from the properties of `HelloEmail`.

**Build** [`render.php`](render.php):

```php
$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->build();

$html = $renderer->render(new HelloEmail(name: 'Ann', url: 'https://example.com'));
```

The same without a class: a template, an array and a template engine:

```php
$html = $renderer->render('hello.html.twig', ['name' => 'Ann', 'url' => 'https://example.com'], TemplateSyntax::NONE);
```

**Run:**

```bash
php examples/01-hello/render.php
```

Open `examples/01-hello/dist/hello.html` and look at its source: the styles of the built-in components are already
in `style=""`, and the button has `bgcolor` and `mso-padding-alt` for Outlook.

Next: [02-styles](../02-styles), your own styling.

# 04. The mail service Substitutions

So far all data was filled in when the email was built. But often the email is built **once**, and the name, links and
amounts for each recipient are filled in by **the mail service at sending time**, from `substitutions` in one request for many recipients.

For this, you write substitutions of the mail service in the template. How exactly depends on the email's template engine (`template_engine`).

```
04-substitutions/
├── render.php                 builds the emails and shows the request to the mail service
├── src/ThankYouEmail.php      simple email class
└── templates/
    ├── components/Layout.html.twig    skeleton with an unsubscribe link
    ├── css/email.css
    └── emails/
        ├── simple.html.twig       template_engine: simple
        ├── liquid.html.twig       template_engine: liquid
        ├── velocity.html.twig     template_engine: velocity
        └── universal.html.twig    one template for any template engine
```

## simple

[`simple.html.twig`](templates/emails/simple.html.twig):

```twig
Thank you, [[Name|customer]]!                        {# → {{Name|customer}} #}
<Button href="[[TrackingUrl]]">Track</Button>
```

Why `[[ ]]`? `{{ }}` in a template is Twig, it would run right away. The engine turns `[[Name]]` into `{{Name}}`
in the finished email, and the mail service fills it in. `[[Name|customer]]` is the default value if there is no substitution.

The email's template engine is set in its template, `<Html syntax="simple">`; here `Layout` passes it on:
`<Layout title="…" syntax="simple">`. The class [`ThankYouEmail`](src/ThankYouEmail.php) has the data only:

```php
#[AsEmail(template: 'emails/simple.html.twig')]
final readonly class ThankYouEmail
{
    public function __construct(public string $orderNumber, public array $items) {}
}
```

The order items in this email are the same for everyone, so they come in the class properties and are filled in at build time
(`{% for item in items %}`). This is how you mix them: shared data right away, personal data with substitutions.

## Liquid

[`liquid.html.twig`](templates/emails/liquid.html.twig): here the order comes in substitutions, and the loop is
a Liquid one. The email has no build data, so it is built without a class, by template name:
`$renderer->render('emails/liquid.html.twig', [], TemplateSyntax::LIQUID)`.

```twig
[% for item in order.items %]            {# → {% for item in order.items %} #}
    <Text>[[ item.name ]]</Text>
[% endfor %]
```

`[% %]` turns into `{% %}` the same way `[[ ]]` turns into `{{ }}`. A loop between table rows does not break when
styles are inlined: the engine takes care of it.

## Velocity

[`velocity.html.twig`](templates/emails/velocity.html.twig): Velocity does not overlap with Twig, so it is written
as is: `$name`, `$!{name}`, `#foreach(...)`, `#if(...)`, `#end`.

## One Template for All Template Engines

[`universal.html.twig`](templates/emails/universal.html.twig) is not tied to a template engine:

```twig
Hello, <Substitution name="Name" default="customer" />!
<Anchor :href="email_unsubscribe_url()">Unsubscribe</Anchor>
```

`render.php` builds it once for each case of `TemplateSyntax`: `SIMPLE`, `LIQUID`, `VELOCITY`, `HANDLEBARS`, `NONE`… Compare the results:
the substitution and the unsubscribe link are written in the right syntax each time.

Every email needs an unsubscribe link: without `{{UnsubscribeUrl}}` the mail service adds its own unsubscribe block at the end of the email.
`email_unsubscribe_url()` picks the right form itself.

## Run

```bash
php examples/04-substitutions/render.php
```

The emails appear in `dist/`, and the console shows a sample `email/send` request: the built HTML, `template_engine` and
`substitutions` for two recipients.

Next: [05-tailwind](../05-tailwind), styles with Tailwind classes.

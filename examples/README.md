# Examples

Go in order: each example adds one new idea to the previous one.

| Example | What you will learn |
|---|---|
| [01-hello](01-hello) | how to build your first email from built-in components |
| [02-styles](02-styles) | how to style an email with your own CSS and make it responsive |
| [03-components](03-components) | how to make your own components: from a single template and with a PHP class |
| [04-substitutions](04-substitutions) | how to leave substitutions of the mail service in an email: simple, Liquid, Velocity |
| [05-tailwind](05-tailwind) | how to write styles with Tailwind classes, theme colors and `mobile:` |
| [06-responsive](06-responsive) | responsive layout: columns, `Background` with an image, mobile-only blocks, theme |
| [07-markdown](07-markdown) | email text in Markdown |
| [08-testing](08-testing) | email tests: text, links, errors, snapshots |

## How to Run

From the package directory:

```bash
composer install
php examples/01-hello/render.php
```

Each example saves the finished email to its own `dist/` directory, for example `examples/01-hello/dist/hello.html`.
Open it in a browser or look at the source: this is the HTML that goes to the mail service.

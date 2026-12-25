# 02. Styles

Styling an email with your own CSS: classes, overriding built-in styles, and responsiveness.

```
02-styles/
├── render.php
├── src/NewsletterEmail.php      email class
└── templates/
    ├── newsletter.html.twig     email
    └── css/email.css            styles
```

**1. Classes in the template.** In [`newsletter.html.twig`](templates/newsletter.html.twig) the components have
classes: `<Heading class="title">`, `<Container class="sheet">`, `<Body class="page">`. The look has no props:
the tags say what is in the email, the CSS says how it looks.

**2. Rules in CSS.** [`email.css`](templates/css/email.css) is added in `render.php`:

```php
EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->addCssFile(__DIR__ . '/templates/css/email.css')
```

The engine moves the rules into the `style=""` of every tag. The built-in component styles are added first, so
your `.title { color: #18181b }` overrides the color of `.lp-heading`.

**3. Boxes.** `Body`, `Container`, `Section`, `Column`, `Background` and `Button` are tables inside. The engine reads
`padding`, `background-color`, `border`, `border-radius`, `text-align`, `gap` and `width` of their classes and writes
them where Outlook takes them; the widths of the columns are counted from the container width minus its padding:

```css
.sheet { padding: 32px; background-color: var(--color-surface); border-radius: 12px; gap: 24px; }
```

- `gap` is the space between the blocks of a box: no margins and no spacers.
- `var(--color-surface)`, `var(--color-background)` are the colors of the theme.

**4. Columns.** The two articles are in a `<Row>`. `gap` is the space between the columns, `.articles .Column` is
every column of the row:

```css
.articles { gap: 24px 16px; }            /* 24px one under another on phones, 16px side by side */
.articles .Column { width: 50%; }
```

On a phone they go one under another on their own.

**5. Phones.** Your own rule for phones goes in `@media` with `!important`:

```css
@media (max-width: 600px) {
    .sheet { padding: 24px 16px !important; }
    .title { font-size: 22px !important; }
}
```

`@media` cannot be moved into `style=""`, so it stays in `<style>` inside `<head>`. For this the email
needs `<Head>`.

**Run:** `php examples/02-styles/render.php` → `dist/newsletter.html`. Make the browser window narrower, and the columns
rearrange.

Next: [03-components](../03-components), your own components.

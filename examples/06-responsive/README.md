# 06. Responsive Layout

An email that looks good both in Outlook and on a phone: `Background` with a background image, columns with a separate
width for phones, a row in reverse order, padding for phones, blocks only for phones or only
for desktop, colors from the theme.

```
06-responsive/
├── render.php                builds the email with a theme and prints warnings
├── src/LaunchEmail.php       email class, EmailPreviewInterface
└── templates/
    ├── launch.html.twig
    └── email.css
```

## Columns

```twig
<Row>
    <Column>A</Column>
    <Column>B</Column>
    <Column>C</Column>
</Row>
```

- Without a width, columns split the row equally, in a `{% for %}` loop too. The space between them is the `gap` of
  the row, their width is CSS:

  ```css
  .features { gap: 24px 16px; }          /* 24px one under another, 16px side by side */
  .links .Column { width: 25%; }         /* every column of the row */
  .phones-image { width: 40%; }          /* one column by its class, the others take the rest */
  ```
- Outlook gets a table with the width of each column in pixels.
- The columns of a line have the same height; `<Row noequal>` turns it off.
- On phones, columns go one under another by default.
- **How many per row on phones.** Give the columns a width in `@media`: 4 links in a line, 2 × 2 on phones:

  ```css
  @media (max-width: 600px) { .links .Column { width: 50% !important; } }
  ```
- **Order.** `<Row reverse>`: on desktop the columns go right to left, on phones in template order.
  The image is first in the template: on desktop it is to the right of the text, on phones above it. Works in Outlook too.
- **Always side by side.** `<Row nostack>`: columns side by side on any screen.
- **Padding on phones** is the same `@media`: `.content { padding: 24px 12px !important; }`.

## Background

```twig
<Background :image="heroImage" class="hero">
    <Heading class="hero-title">{{ title }}</Heading>
    <Button :href="url">See it</Button>
</Background>
```

```css
.hero { height: 320px; padding: 48px; background-color: var(--color-secondary); text-align: center; vertical-align: middle; gap: 16px; }
@media (max-width: 600px) { .hero { height: 240px !important; padding: 24px !important; } }
```

A background image with content on top of it. Outlook for Windows does not show HTML background images, so it
gets the same image in VML. `background-color` is the color under the image and for when images are turned off.

## Mobile Only, Desktop Only

`<MobileOnly>` and `<DesktopOnly>`: the breakpoint is set by the theme's `mobileBreakpoint`. `<Head>` is required:
the rules for phones live in `@media` inside `<head>`.

## Theme

```php
->setTheme(new Theme(
    colors: ['primary' => '#7c3aed', 'link' => '#7c3aed'],
    fontFamily: 'Inter, Helvetica, Arial, sans-serif',
    darkColors: ['background' => '#09090b', 'surface' => '#18181b', 'text' => '#e4e4e7', 'primary' => '#a78bfa'],
    headings: [1 => ['size' => 32, 'lineHeight' => 40, 'mobileSize' => 26]],
    variants: ['Button' => ['wide' => ['width' => 'full']]],
))
```

Colors of buttons, links and text, the font, container width and the phone breakpoint are set in one place.
In CSS the colors are variables: `background-color: var(--color-primary)`.

- `darkColors` are the token colors in the email client's dark mode. Open `dist/launch.html` in a browser and switch
  the system theme: everything written with `var(--color-…)` changes its color. `<Img dark:src="...">` is a logo of
  the dark mode.
- `headings` are the heading sizes, with their own sizes on phones.
- The look of every button is a rule of the name of the component: `.Button { border-radius: 999px; }`. A second look
  is a class: `<Button class="outline">`.
- `variants` are for props CSS has not. They are written as attributes without a value: `<Button wide>` is
  `<Button width="full">`.

**Run:** `php examples/06-responsive/render.php` → `dist/launch.html`, `dist/launch.txt`, and in the console,
the email size and warnings.

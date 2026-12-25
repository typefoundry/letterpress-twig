# 05. Tailwind

Instead of a separate CSS file, Tailwind classes right in the template.

```
05-tailwind/
├── render.php                 theme and Tailwind
├── src/WelcomeEmail.php
└── templates/
    └── welcome.html.twig
```

**1. Install the compiler**, a PHP port of Tailwind 4; Node.js is not needed:

```bash
composer require tailwindphp/tailwindphp
```

**2. Enable it** in [`render.php`](render.php) together with the theme:

```php
EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->setTheme(new Theme(colors: ['primary' => '#7c3aed']))
    ->enableTailwind()
```

The theme becomes the `@theme` for Tailwind: `bg-primary`, `text-heading`, `text-muted`, `font-sans`, `rounded-button`
give the same colors and fonts as the built-in components. You can add your own Tailwind configuration:
`->enableTailwind('@theme { --color-brand: #3b82f6; }')`.

**3. Write classes** in [`welcome.html.twig`](templates/welcome.html.twig):

```twig
<Heading class="text-3xl font-bold text-heading mobile:text-2xl">Welcome!</Heading>
```

**On a box they work in Outlook too.** `p-*`, `gap-*`, `bg-*`, `rounded-*`, `border`, `text-center` and `w-*` of
`Body`, `Container`, `Section`, `Row`, `Column`, `Background` and `Button` are read like the same rules of a CSS file:

```twig
<Container class="p-8 mobile:p-4 bg-surface rounded-xl gap-6">
<Column class="w-1/3">
```

is `.sheet { padding: 32px; background-color: var(--color-surface); border-radius: 12px; gap: 24px; }` with the padding
of 16px on phones, and `.step { width: 33.333%; }`.

**Emails are built desktop-first.** Outlook does not understand `@media`, so classes without a prefix are for desktop,
and `mobile:` changes them on phones (the breakpoint is the theme's `mobileBreakpoint`). This is the opposite of websites, where
Tailwind is mobile-first.

Tailwind is made for browsers, so the engine converts its classes into what email clients understand:

| Tailwind | In the email |
|---|---|
| `text-zinc-900` (`oklch(...)`) | `color: #18181b` |
| `p-4` (`1rem`) | `padding: 16px` |
| `mobile:text-2xl` | `@media (max-width: 600px) { … !important }` |
| `sm:text-3xl` | `@media (min-width: 640px) { … !important }` |
| `hover:underline` | `:hover { … }` |

Do not use `flex` and `grid`: email clients do not support them, and the email checks will warn you. Make columns with
`<Row>` and `<Column>`.

**Run:** `php examples/05-tailwind/render.php` → `dist/welcome.html`.

# 03. Custom Components

Five components, from the simplest to the most complex, and an email built from them. The email itself is a class too:
`OrderEmail`.

```
03-components/
├── render.php
├── src/
│   ├── OrderEmail.php                  email class
│   ├── Price.php                       component with a class: formats a price
│   └── OrderSummary.php                component with a class: calculates the order total itself
└── templates/
    ├── components/
    │   ├── Badge.html.twig             component from a single template
    │   ├── Card.html.twig              component with a slot
    │   ├── Layout.html.twig            shared skeleton for all emails
    │   ├── price.html.twig             Price template
    │   └── order_summary.html.twig     OrderSummary template
    ├── css/email.css                   styles
    └── emails/
        └── order.html.twig             email
```

## 1. Badge: a Component from a Single Template

A file in `templates/components/` is already a component, and `<Badge>` finds it by the file name.

```twig
{# templates/components/Badge.html.twig #}
{% props label, tone = 'neutral' %}
<span {{ attributes.defaults({class: 'badge badge-' ~ tone}) }}>{{ label }}</span>
```

```twig
<Badge label="Paid" tone="success" />
```

`{% props %}` declares the props: `label` is required, `tone` has a default value. The other attributes
(`class`, `data-*`) go to `attributes`.

## 2. Card: a Component with Slots

Besides the main content, the card has a footer. What is between the tags is the `content`; a second place is a slot
with a name:

```twig
<Card title="Your order">
    Main text
    <Slot name="footer">Footer</Slot>
</Card>
```

```twig
{# templates/components/Card.html.twig #}
{% props title = '' %}
<Section class="card">
    {% if title %}<Heading h3 class="card-title">{{ title }}</Heading>{% endif %}
    {{ content }}
    {% if slots.footer is not empty %}
        <Text class="card-footer">{{ slots.footer }}</Text>
    {% endif %}
</Section>
```

The look of the card is its class in `email.css`:

```css
.card { padding: 16px 20px; border: 1px solid var(--color-border); border-radius: 10px; gap: 8px; }
```

## 3. Layout: the Skeleton of All Emails

`Html`, `Head`, `Body`, `Container` and the footer repeat in every email. Move them to a component, and the email
starts right with the content:

```twig
<Layout title="Order #{{ order.number }}" preview="Thank you for the order">
    ...email content...
    <Slot name="footer">...footer...</Slot>
</Layout>
```

## 4. Price: a Component with a PHP Class

```php
#[AsEmailComponent(name: 'Price', template: 'components/price.html.twig')]
final class Price
{
    public string $currency = 'EUR';
    private float $amount = 0.0;

    public function mount(float|int|string $amount): void { /* validation */ }

    public function getFormatted(): string { /* 1 234.50 EUR */ }
}
```

```twig
{# templates/components/price.html.twig #}
<span class="price">{{ this.formatted }}</span>
```

- `currency` is a public property: the prop `currency="USD"` is written to it;
- `amount` is taken by `mount()`: it is a good place to validate data;
- `this` in the template is the object itself, `this.formatted` calls `getFormatted()`.

The class must be registered: `->addComponent(Price::class)` in [`render.php`](render.php).

## 5. OrderSummary: a Component That Calculates Its Own Data

It gets a list of items, calculates the total, discount and quantity itself, and uses `Price`, `Row` and `Column` inside.
The email needs just one line:

```twig
<OrderSummary :items="order.items" :discount="order.discount" currency="EUR" />
```

The colon before `:items` means the value is a Twig expression (an array), not a string.

Each line is a `<Row nostack>`: the price stays on the right of its item on phones too. The width of the price is
CSS, `.line-price { width: 35%; text-align: right; }`; the column without a width takes the rest.

## 6. OrderEmail: the Email Itself

The email works the same way as a component with a class: properties are template variables, methods are called through `this`.

```php
#[AsEmail(template: 'emails/order.html.twig')]
final readonly class OrderEmail
{
    public function __construct(
        public string $customerName,
        public string $orderNumber,
        public array $items,
        // ...
    ) {
    }

    public function getSubject(): string
    {
        return 'Order #' . $this->orderNumber;
    }
}
```

```twig
<Layout :title="this.subject">
    <Heading>Thank you for the order, {{ customerName }}!</Heading>
    <OrderSummary :items="items" :discount="discount" :currency="currency" />
```

`render.php` builds it in one line, `$renderer->render($email)`, and takes the email subject from the same object:
`$email->getSubject()`.

**Run:** `php examples/03-components/render.php` → `dist/order.html`.

Next: [04-substitutions](../04-substitutions), substitutions of the mail service.

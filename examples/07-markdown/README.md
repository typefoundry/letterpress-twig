# 07. Markdown

You can write the email text in Markdown, right in the template or taken from data, for example from an admin panel.

```
07-markdown/
├── render.php
├── src/ArticleEmail.php
└── templates/article.html.twig
```

You need a parser: `composer require league/commonmark`.

```twig
<Markdown>
    ## {{ title }}

    Hi **[[Name|there]]**, the full list is [on the site]([[ChangelogUrl]]).
</Markdown>

<Markdown :text="body" />
```

- The text indentation in the template is removed: you can indent it like the rest of the layout.
- Twig (`{{ title }}`), substitutions of the mail service (`[[Name]]`, including in a link URL) and components
  (`<Anchor :href="email_unsubscribe_url()">`) work inside.
- GitHub Flavored Markdown is supported: tables, lists, `~~strikethrough~~`.
- Tags get the classes of built-in components: paragraphs get `lp-text`, headings `lp-heading`, links `lp-link`.
  So the theme and your CSS apply to them.

Text from data (`:text="body"`) is escaped like any data: HTML and substitutions of the mail service in it
do not run.

**Run:** `php examples/07-markdown/render.php` → `dist/article.html`.

# CHANGELOG

## 1.2.8

-   A component made in PHP: `{{ block }}` prints an object with `#[AsEmailComponent]`, `new Cart($items)`, as its tag
-   The data of a component can be in its constructor, `__construct(public array $items)`: its public arguments are the props
    of the tag

## 1.2.7

-   The rules of the names of the other boxes, `.Section`, `.Column`, `.Row`, `.Container`, `.Body`, `.Background`, take any
    CSS too, as `.Button` in 1.2.6: a `box-shadow`, a font, `letter-spacing` were in no e-mail

## 1.2.6

-   The text styles of a rule `.Button { … }` (`font-family`, `font-size`, `letter-spacing`), on phones too, and
    `.Button:hover` were in no e-mail: they are on the link of the button now, as the ones of a class

## 1.2.5

-   The dark mode in the new Outlook: the light text of a dark theme was on the light page. It drops the rules with
    `:not()`, the background of the page and of `<Code>` had one

## 1.2.4

-   Outlook.com and the Outlook apps dropped the rules of `<style>` after the first `@media`: the minifier wrote `}}`
-   No `bgcolor` of a gradient (`background: linear-gradient(…)`): it is not a color, some clients showed a random one

## 1.2.3

-   A message forwarded in the new Outlook: the text of a `<Button>` with a width went to a second line, the names of the
    columns of `<Table cards>` were shown in every cell, `<MobileOnly>`, `<DarkOnly>`
    and the `darkSrc` of `<Img>` were shown always

## 1.2.2

-   A box with a background and a color of its text that do not change in the dark mode keeps both: the light text of the
    dark mode of the theme was put on the light background
-   The preview warns of a text hard to read in the dark mode: a box with a light background and no color of its text

## 1.2.1

-   `{{ text|nl2br }}`, `{{ name|e }}` and the filters and functions of an application with `is_safe: ['html']` give their
    HTML: it was escaped once more, `<br />` was a text in the e-mail
-   A long word or a link written out breaks at the end of the line: it made the whole e-mail wider than the phone
-   A fluid `<Img>` fits the phone in a mail client that drops `<style>`, as the Gmail app with an account of another service
-   The text version: the code keeps its indentation, a link written out is printed once although it has UTM parameters, a
    number or a dash in a cell of its own is on the line of its text

## 1.2.0

-   `EmailRendererBuilder::setMinify()` takes an `HtmlMinifier` too: `new HtmlMinifier(compactAttributes: false)` keeps the classes of
    the components (`lp-*`) and the spaces of `style=""` in the built HTML, the core removes them now to make the e-mail smaller

## 1.1.0

-   The places of the tags in the compiled templates, for the preview (`TagTrace`)

## 1.0.0

-   The web-types of a package linked by Composer from outside the project lead to its files through `vendor/`
-   The class of a `<Row>` reaches the columns with a class of their own too: its `border-top` or `box-shadow` was lost there
-   `<Row nostack>`: a column with a `width` in px stays px on phones with a `gap`, a `divider` or a box of the row as
    well, it became a share of the row. The gap is outside of that width
-   `<Button {{ ...props }}>`: the props of an array, as in JSX and Symfony UX; the later ones win. `{{ ...attributes }}`
    passes the attributes of a component on
-   A comment between the props, `<Button {# main #} href="…">`, is left out: its words were attributes of the HTML
-   **BC break**: `{{ x }}` without `...` between the props is an error that says what to write: it was attributes of
    the HTML
-   The web-types: the descriptions of the components show the look as CSS, not as props; `widths`, `offsets` and
    `mobile:widths` of a `<Row>` are not completed
-   Dark mode: a `<Body>` with a background or a text color of its own (`background-color: #4a0f1e`, not a token) keeps it,
    the theme no longer paints it over. For a page that turns dark, use a token or a rule of `prefers-color-scheme: dark`
-   New Outlook for Windows: the image of `<Background>` is written as `background-image`, `background-size`…, not as one
    `background`. Its reading pane dropped that one and showed a corner of the image. In a CSS of your own write a gradient
    as `background-image` too
-   New Outlook for Windows, a message forwarded: a `<Button>` on the left keeps the padding under it (no `align="left"`
    where it is not needed), a round one has no stripe on its sides (the background is of its cell only)
-   New Outlook for Windows: a `border-radius` of several values is inlined as the properties of the corners
    (`border-top-left-radius`…). Its reading pane kept the first value only, for all four corners
-   Outlook for Windows (Word): a `<Button bulletproof>` inside a `<Background>` is the HTML one, a VML button in the VML
    of the background was not shown; the `padding` and the `valign` of `<Background>` work there; the VML button has the
    size of the HTML one with its border, and the Windows font of the theme
-   Outlook for Windows (Word) replaces each web font by the next one of its own list that Windows has (`mso-font-alt`):
    a serif of the headings became the sans of the text, or a font only a Mac has, and then Times New Roman
-   The `border` of the class of a `<Button>` is drawn once, on its cell: it was on the link too, a line twice as thick
    and a button higher than the one without a border beside it
-   `<Row divider>` with three columns and more: the line is in the middle of the gap
-   `<Button>` on the left or on the right is not a float any more: it holds its height, so the bottom padding of a
    `<Background>` around it is not lost and the text after it goes under it. Two buttons in a line are two `<Column>`s
-   Dark mode: a color of a class that is not a token (`color: #2a1a14`) stays as it is, the dark color of `.lp-text`
    no longer takes its place; the rules of `@media (prefers-color-scheme: dark)` of a stylesheet win over the inlined
    colors without `!important`, in Outlook too; `dark:` of a tag wins over its classes
-   Dark mode: the line of `<Row divider>` takes the dark color of the theme; a class of `<Hr>` (`hr.rule`) sets its own
-   A column in % with a padding keeps its width: the padding no longer narrows the other columns of the row
-   **BC break**: `<Row inline>` (with `nowrap`) is removed: a row is of columns. Links and badges are words of a
    `<Text>`, buttons and icons `<Column>`s with a `width` in px, `nostack` to keep them in a line on phones. The old
    props are a warning
-   **BC break**: the columns of a `<Row>` are of the same height by default, the cells of a table; `noequal` is the
    layout before: blocks that stack without `@media` too, each as tall as its content. A row with a column that has
    a width of its own on phones is laid out so by itself (`equal` ignored that width)
-   `<Row divider>` draws the line without a `gap` too, and with `reverse` between the columns, not on the outer edge
-   `<Row nostack>` with columns in px narrower than the row: the empty space around them is what they leave, it no
    longer pushes the row out of a phone; the `width` of the class of a row works in every layout
-   **BC break**: `<Table stack>` is `<Table cards>` (the class `lp-table-stack` is `lp-table-cards`): `stack` of a
    `<Row>` puts its columns one under another, a table makes a card of each row. The old name is a warning
-   The hints and the web-types of the IDE name a flag that is on by default as it is written: `nostack`, `noequal`,
    `nolines`
-   `<Img>` without `width` fills the box it is in: the width of the column, the section or the container in px (for
    Outlook), fluid on phones; no warning. A linked image with `alt=""` is a warning: it is never decorative
-   `<Row :stack="false">`: a width in px stays px on phones, a column without width takes the rest (an avatar, a
    name and a button in one line); it was a share of the desktop row, a 72 px avatar was 40 px on a phone.
    `mobile:width` there is a warning: it is not used
-   `<Table stack>` on phones: an empty cell is no line of the card, the rows of `foot` stay lines (the name, the value)
-   `<Markdown>` in a box with a color takes it, as `<Text>` does: its paragraphs, headings, items and cells
-   `<head>` keeps `a[x-apple-data-detectors]` (the dates, addresses and codes Apple Mail turns into links keep the
    look of the text) and `#outlook a { padding: 0; }`
-   `{% trans_default_domain 'x' %}` of a template reaches the content of its components: Symfony applies it to its
    own module only, and the content of a component is an embedded template, so `|trans` there took `messages`
-   A column without a width after a column whose width is Twig (`width="{{ share }}%"`) takes the rest of the row,
    not an equal share: the two together no longer overflow it
-   `<Markdown :text="…">` of the data is Markdown in every template engine: its `**` (Mailchimp) and its `#`
    (Velocity) were made safe before it was read, so they were text; now the HTML of the Markdown is made safe, and a
    substitution of the data still never becomes one
-   `--color-scheme: light only` of a theme (`Theme::$colorScheme`): `<meta name="color-scheme" content="light only">`,
    the Gmail apps no longer recolor the e-mail; the dark rules stay for Apple Mail and iOS
-   `<Body>` repeats the `lang` and `dir` of `<Html>` on its first table: Gmail, Outlook.com and others drop `<html>`
-   The accessibility check no longer counts a `<List>` (`role="list"`), a `<Table>` or a table with a `<caption>` as
    a layout table without `role="presentation"`
-   Outlook for Windows (Word): `table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }` in `<head>`, in
    `<!--[if mso]>`, against the gaps around the tables; `mso-line-height-rule: exactly` before each `line-height` in
    px of `style=""`, so the lines are not higher than given (as MJML and Maizzle). About 1.5 KB more in an e-mail
-   `style="…"` is always in double quotes, a font in it in single ones (`font-family: 'Courier New'`): the inliner
    wrote `style='font-family: "Courier New"'`, and the new Outlook dropped the dark mode of such a tag
-   The rules of `css_files` and of `<Style>` whose colors are tokens (`.track { color: var(--color-heading) }`)
    get their dark mode in `<head>` (`Theme::darkCssOf()`): a text, a background, a border of a class of the
    application switches with the theme, not only the boxes. The preview: the new Outlook and Outlook.com show the
    dark mode of the e-mail (`prefers-color-scheme`), as Apple Mail; the partial inversion is the classic Outlook
-   No space between two conditional comments of Outlook in the built HTML: the inline-block columns of a row
    (`</div><!--[if mso]></td><![endif]--> <!--[if mso]><td>…`) no longer wrap where `font-size: 0` is lost
-   The class names with `:`, `/`, `!`, `[…]`… are renamed in the HTML and in `<style>` (`Css\SafeClassNames`, as
    `safeClassNames` of Maizzle): `mobile:mt-0` → `mobile-mt-0`, `mobile:!block` → `mobile-i-block`, `w-1/2` →
    `w-1-2`, `text-[#484848]` → `text-_484848`. Gmail drops a rule whose selector has an escaped character
    (`.mobile\:mt-0`), so the `mobile:` classes of Tailwind did nothing there. `[class*="dark:border-"]` follows the
    names. A stylesheet or a test that looks for the old names in the built HTML is to be changed
-   `rem` of the stylesheets and of `<style>` is `px` (16px) in the built e-mail, the rules of `@media` too (as the
    `pixelBasedPreset` of React Email): Outlook and some webmails do not know `rem`. A `style="…"` written in the
    template is left as it is, the linter tells about it
-   `<Row :stack="false">` and `<Grid :stack="false">`: a plain table, a cell a column in `%`, instead of inline-block
    columns and a table for Outlook alone; the same in every mail client, the e-mail is smaller. The rest of a row
    narrower than its columns is an empty cell, by `align`
-   `class="{{ cond ? 'x' : null }}"` on a component keeps its own classes (`lp-row`…): a `null` or `false` class or
    style no longer replaces the ones of the component
-   The classes of the components start with `lp-` (Letterpress), not `ee-`: `lp-text`, `lp-button`, `lp-bg-surface`,
    `lp-mp-16`… A stylesheet that styles them (`.ee-text { margin: 0; }`) is to be changed. The prefix is
    `Css\CssClass::PREFIX`, the classes made of a value are `CssClass::of('mp', '16')`
-   The brand of a theme is removed: `Theme::$brand`, `Theme::brand()`, the `brand` argument of `Theme` and of
    `ThemeCss::theme()`. A theme is the look of the e-mails; the name, the logo, the address of the sender are a
    component of the application with its data
-   PHP 8.2+ (was 8.3+) for `typefoundry/letterpress` and `typefoundry/letterpress-twig`: no typed class constants.
    The tests run on PHPUnit 11 or 12, PHPStan checks the code for PHP 8.2 (`phpVersion: 80200`)
-   The inside of `typefoundry/letterpress`, without a change of the e-mails:
    -   one way of the props of a component for every adapter: `Component\PropsPipeline` (the theme, the variants,
        the classes, the title of `<Head>`, the bool strings, the unknown props) and `Component\PropsMounter` (a
        required prop, a wrong type). `ElementRenderer` (the e-mails written in PHP) checks the props as a template
        does now;
    -   `Layout\` is gone: `Rendering\State\` (`RowState`, `GridState`, `ListState`, `RowChecker`, and the contexts
        `RowContext`, `GridContext`, `ListContext`, `InlineContext` instead of arrays), `Rendering\Sizes` (was
        `LayoutFunctions`); `RenderContext::layout()` is `inherited()`;
    -   what a component is, is said by its class: `Rendering\BoxComponent`, `SizedComponent` (`sizeProps()`),
        `TextComponent` (`tag()`), instead of the lists of names `BuiltinComponents::BOXES`, `SIZES`, `NAMES`;
        a component of the application can be a box. `BuiltinComponents::CLASSES` lists the built-in ones;
    -   one reading of CSS, `Css\CssParser`: the classes that are props, the CSS of a theme, the checks, the dark rules
        of Tailwind; a brace or a semicolon in a string, an escaped comma of a selector are not syntax;
    -   the inliner gets only the rules whose classes the e-mail has (`CssInliner::usedRules()`): a tenth faster;
    -   the Twig functions of the old templates of the layout components are removed: `email_column_width`,
        `email_row_state`, `email_grid_state`, `email_row_check`, `email_mobile_width_class`, `email_padding_x`,
        `email_css_padding`, `email_css_size`, `email_preview_padding`, `email_highlight`…; PHPStan is clean
-   `typefoundry/letterpress`: what talks to the world outside it is in `Typefoundry\Letterpress\Infrastructure\`:
    `Cache\RenderCache`, `Css\CssInliner`, `Css\FileCssProvider`, `Css\Tailwind\TailwindCssProvider`,
    `Css\Tailwind\OklchColorConverter`, `Markdown\MarkdownRenderer`, `Spam\PostmarkSpamChecker`,
    `Spam\SpamdSpamChecker`, `Links\LinkChecker`, `Compatibility\CanIEmail`, `Testing\EmailAssertions` (was
    `Typefoundry\Letterpress\Cache\RenderCache`, `…\Inspection\Spam\PostmarkSpamChecker`…); the interfaces and the
    results stay where they were. The markers of `<Mso>` are `Mso::OPEN` and `Mso::CLOSE`
-   Whether a class gives a `Text`, a `Heading` or an `A` its own color is read from the CSS of the CSS framework
    (`RenderContext::classGivesColor()`), not from its name: an `@utility` with a color, `text-[rgb(…)]`,
    `text-current` win over the color of the box too; without a framework a class has no CSS and the text takes the
    color of the box. `LayoutFunctions::tailwindMobileWidth()` and `email_tailwind_mobile_width()` are removed:
    `mobile:w-1/2` of a column is its `mobile:width` by the CSS of Tailwind (`BuiltinComponents::SIZES`)
-   `<Hero>` is removed: it was a `<Background>` of a fixed height. A banner is
    `<Background image="…" height="320" mobile:height="240" valign="middle" align="center">` (or `h-80 mobile:h-60`
    classes, or a variant of the theme); `Background` has `mobile:height` now and grows with its content in Outlook
    too. A box with a dark color alone keeps the light color of the box around for the texts inside
-   Fixes of what the pages of the components found (`tests/Component/DocumentedIssuesTest.php`):
    -   `Hero`, `Background`: the padding of a CSS class is no longer on the cell too (twice);
    -   `<Markdown>`: the indentation of its first line is kept, so the common one is removed (the pre-lexer opens
        the default block before the indentation of the first line of text);
    -   the dark mode: the head, stripes, foot and lines of `Table` and the markers of `List` switch (token
        classes); a code with a `bg-` class keeps it; `dark:border-` of an `Hr` wins over the theme; `DarkOnly` and
        `LightOnly` work in Outlook.com and without dark colors; the `dark:` classes of Tailwind get the rules of
        Outlook.com (`TailwindCssProvider` is a `HeadCssInterface`);
    -   `Body` gives its color to the texts inside; a dark color alone of a box reaches them too;
    -   `<Font>` sets the font of the body, the headings and the buttons instead of `* { font-family }`, which was
        inlined into every tag, `<head>` and `<meta>` included;
    -   `Grid divider`: not before the first column of a line, not on phones when the columns stack;
    -   the width and height classes of `Spacer`, `Hero` (`h-6`, `mobile:h-3`) and of a `Column` of a `Row`
        (`w-1/3`, `mobile:w-1/2`) are their props (`BuiltinComponents::SIZES`);
    -   `border` of Tailwind out of a box is solid; `my-0` on a highlighted `CodeBlock` wins over its margin;
    -   the content of `<Mso>` gets the CSS (an element until the inliner, the comment of Outlook after it);
    -   the text version decodes the defaults of the substitutions (`{{Name|a "q"}}`, not `&quot;`);
    -   a missing required prop is named: `E-mail component "CodeBlock" requires the "code" prop`;
    -   the short colors of a `style='…'` in single quotes are long too (`#fff` → `#ffffff`)
-   `<Link>` is `<A>` (class `Components\Main\A`), and `<Col>` of `<Grid>` is `<Column span="...">`, the column of
    `<Row>` too: in a grid it takes `span`, `offset`, `mobile:span` and the box of the grid, in a row `width`. The IDEs
    parse `<Link>` and `<Col>` as the void `<link>` and `<col>` of HTML and take their closing tags for mistakes.
    `<A>` is a component without a prefix though it has no small letter (`<TABLE>` of old HTML is still not one).
    `Column` takes `mobile:padding` in a grid too; its `valign` is `''` by default (top in a row)
-   The web-types of PhpStorm: with `ideProject`, the class and the template in the description of a component are
    links that open them in the IDE (`jetbrains://php-storm/navigate/reference?project=...&path=...:line`)
-   The Twig of Letterpress as a package of its own, without Symfony: `Typefoundry\Letterpress\Twig\`, out of
    `typefoundry/letterpress-bundle` (which requires it): the tags of the components, `EmailRendererBuilder`,
    `EmailRenderer`, `TemplateEmailFinder`, the web-types of PhpStorm, the examples without a framework

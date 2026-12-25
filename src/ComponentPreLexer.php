<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Error\SyntaxError;
use Twig\Source;
use Typefoundry\Letterpress\Rendering\TagTrace;

/**
 * Rewrites the HTML-like syntax of an e-mail template into Twig before it is tokenized:
 *
 * - <twig:Name a="text" :b="expr" c>...</twig:Name> and <twig:Name /> → {% email_component 'Name' with {...} %}
 *   ...{% end_email_component %}. Content outside <twig:block> goes to the "content" block of the component;
 * - <twig:block name="footer">...</twig:block> inside a component → {% block footer %}...{% endblock %};
 * - <twig:Row>: the number of its direct <twig:Column> children goes to its "columns" prop, unless it is given;
 *   with it the classes of the columns go to "widths" (class="w-1/2" → 'class:w-1/2', no class → 'class:'): the Row
 *   reads their widths and margin-left of the CSS, wraps them when they are over 100%, the columns without one share
 *   what the others leave, as in MJML. A column under a {% for %} or an {% if %}, or of a class of an expression or
 *   with Twig inside, is counted by the Row when it is rendered, with its width;
 * - [[Name]] / [% if x %] (SubstitutionAliases) → {{Name}} / {% if x %} of the built e-mail, as text.
 *
 * Attribute values: "text" is a string, {{ expr }} inside it is Twig, [[Name]] inside it stays {{Name}};
 * :name="expr" is a Twig expression; a name without a value is true; {{ ...props }} gives the props of an array, the
 * later ones win, as in JSX; {# a comment #} between the attributes is left out. The text is a string of the template
 * (email_trust()), so its substitutions are not escaped like the data (DataEscaper).
 *
 * The prefix is "twig:", as of Symfony UX TwigComponent; more of them can be given (["twig", "mail"]), "twig" is always one of them:
 * the built-in components are written with it.
 *
 * Without a prefix, as in JSX and React Email: <Button href="...">, <Ui:Alert>. A tag is a component when its name starts
 * with a capital letter and has a small one: <Button>, <Hero:Centered>; <table>, <a> and the capitals of old HTML
 * (<TABLE>, <TD>) stay HTML.
 *
 * Twig code ({{ }}, {% %}, {# #}, verbatim) is copied as is. Line breaks are kept, so Twig reports the lines
 * of the original template.
 */
final class ComponentPreLexer
{
    public const DEFAULT_PREFIX = 'twig';
    public const BLOCK_TAG = 'block';
    /** <Slot name="footer">: a named block of the content of a component, <twig:block name="footer"> */
    public const SLOT_TAG = 'Slot';
    public const ROW = 'Row';
    public const COLUMN = 'Column';
    public const COLUMNS_PROP = 'columns';
    public const WIDTHS_PROP = 'widths';

    /** An item of "widths" that is the class of a column: the Row reads its width of the CSS */
    public const CLASS_WIDTH = 'class:';
    public const DEFAULT_BLOCK = 'content';
    /** The name of {{ ...props }} among the attributes, the spread of a Twig hash */
    private const SPREAD = '...';
    private const NAME_PATTERN = '/[A-Za-z_][A-Za-z0-9_:.\-]*/A';
    private const PREFIX_PATTERN = '/^[a-z][a-z0-9\-]*$/';
    /** A component without a prefix: <Button>, <Ui:Alert>, followed by a space, "/" or ">" */
    private const BARE_NAME_PATTERN = '/[A-Z][A-Za-z0-9_]*(?::[A-Z][A-Za-z0-9_]*)*(?=[\s\/>])/A';
    private const BARE_TAG_PATTERN = '/<\/?(?:[A-Z][A-Za-z0-9_]*[a-z]|A(?=[\s\/>]))/';
    /** Components without a small letter: the link <A href="..."> */
    private const CAPITAL_COMPONENTS = ['A'];
    /** The prefix of a tag without one */
    public const NO_PREFIX = '';
    private const BLOCK_NAME_PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]*$/';
    private const VERBATIM_OPEN_PATTERN = '/\{%[-~]?\s*verbatim\s*[-~]?%\}/A';
    private const VERBATIM_CLOSE_PATTERN = '/\{%[-~]?\s*endverbatim\s*[-~]?%\}/';

    private string $input = '';
    private int $position = 0;
    private int $length = 0;
    private int $line = 1;
    private ?Source $source = null;
    /** Whether the places of the tags are written: TagTrace::id() */
    private bool $places = false;

    /**
     * Open <twig:...> tags, the innermost last; "columns": the <twig:Column> children of a Row.
     *
     * @var list<array{name: string, prefix: string, isBlock: bool, inDefaultBlock: bool, columns: int, widths: list<?string>, marker: ?string, attributes: list<string>, controlDepth: int, dynamic: bool}>
     */
    private array $stack = [];

    /** The {% for %} and {% if %} open at the position: a column inside one of them is not counted */
    private int $controlDepth = 0;

    /** @var array<string, string> the marker of a Row → its props with "columns" */
    private array $columnEntries = [];

    /**
     * {% trans_default_domain 'x' %} of the template: Symfony applies it to its module only, and the content of a
     * component is an embedded template, so it is repeated at the beginning of each block of a component.
     */
    private string $translationDomain = '';

    /** @var list<string> */
    private readonly array $prefixes;

    /**
     * @param list<string> $prefixes of the tags: <twig:Button>, <twig:Button>...
     * @param bool         $bareTags <Button> without a prefix, as in JSX
     */
    public function __construct(
        private readonly SubstitutionAliases $aliases = new SubstitutionAliases(),
        array $prefixes = [self::DEFAULT_PREFIX],
        private readonly bool $bareTags = true,
    ) {
        foreach ($prefixes as $prefix) {
            if (1 !== preg_match(self::PREFIX_PATTERN, $prefix)) {
                throw new \InvalidArgumentException(\sprintf('Tag prefix "%s" must be lowercase letters, digits and "-"', $prefix));
            }
        }
        $this->prefixes = array_values(array_unique([self::DEFAULT_PREFIX, ...$prefixes]));
    }

    /**
     * @param bool $places the place of each component in the template too, for TagTrace
     *
     * @throws SyntaxError
     */
    public function preLex(string $code, ?Source $source = null, bool $places = false): string
    {
        $code = str_replace(["\r\n", "\r"], "\n", $code);
        $hasTags = false;
        foreach ($this->prefixes as $prefix) {
            $hasTags = $hasTags || str_contains($code, '<'.$prefix.':');
        }
        $hasTags = $hasTags || ($this->bareTags && 1 === preg_match(self::BARE_TAG_PATTERN, $code));
        if (!$hasTags
            && !str_contains($code, $this->aliases->variable[0])
            && !str_contains($code, $this->aliases->block[0])
        ) {
            return $code;
        }

        $this->input = $code;
        $this->position = 0;
        $this->length = \strlen($code);
        $this->line = 1;
        $this->source = $source;
        $this->places = $places;
        $this->stack = [];
        $this->columnEntries = [];
        $this->controlDepth = 0;
        $this->translationDomain = 1 === preg_match('/\{%-?\s*trans_default_domain\s+(.+?)\s*-?%\}/s', $code, $domain)
            ? '{% trans_default_domain '.$domain[1].' %}'
            : '';

        $output = '';
        while ($this->position < $this->length) {
            if ($this->check('{#')) {
                $output .= $this->copyUntilAfter('#}');
            } elseif (1 === preg_match(self::VERBATIM_OPEN_PATTERN, $this->input, $m, 0, $this->position)) {
                $output .= $this->openDefaultBlock().$this->copyVerbatim();
            } elseif ($this->check('{{')) {
                $output .= $this->openDefaultBlock().$this->copyUntilAfter('}}');
            } elseif ($this->check('{%')) {
                $tag = $this->copyUntilAfter('%}');
                $this->countControl($tag);
                $output .= $this->openDefaultBlock().$tag;
            } elseif ($this->check($this->aliases->variable[0])) {
                $output .= $this->openDefaultBlock().$this->verbatim($this->consumeVariableAlias());
            } elseif ($this->check($this->aliases->block[0])) {
                $output .= $this->openDefaultBlock().$this->verbatim($this->consumeBlockAlias());
            } elseif (null !== ($prefix = $this->matchTag('</'))) {
                $output .= $this->closeTag($prefix);
            } elseif (null !== ($prefix = $this->matchTag('<'))) {
                $output .= $this->openTag($prefix);
            } else {
                $char = $this->input[$this->position];
                if ("\n" === $char) {
                    ++$this->line;
                } elseif (!ctype_space($char)) {
                    $output = $this->openDefaultBlockBeforeIndentation($output);
                }
                $output .= $char;
                ++$this->position;
            }
        }

        // A tag left open: the stack is filled by the methods called in the loop
        $last = $this->lastOpenTag();
        if (null !== $last) {
            throw $this->error(\sprintf('Closing tag "</%s>" not found', self::tag($last['prefix'], $last['name'])));
        }

        return strtr($output, $this->columnEntries);
    }

    /**
     * @return string|null the prefix of the tag at the position: "<twig:" → "twig"
     */
    private function matchTag(string $opening): ?string
    {
        foreach ($this->prefixes as $prefix) {
            if ($this->check($opening.$prefix.':')) {
                return $prefix;
            }
        }
        // <Button>: a capital, then a small letter somewhere in the name; <TABLE> of old HTML is not a component,
        // <A> is (the <A HREF> of old HTML too)
        if ($this->bareTags && $this->check($opening)
            && 1 === preg_match(self::BARE_NAME_PATTERN, $this->input, $match, 0, $this->position + \strlen($opening))
            && (1 === preg_match('/[a-z]/', $match[0]) || \in_array($match[0], self::CAPITAL_COMPONENTS, true))
        ) {
            return self::NO_PREFIX;
        }

        return null;
    }

    /**
     * "twig:Button", or "Button" without a prefix.
     */
    private static function tag(string $prefix, string $name): string
    {
        return self::NO_PREFIX === $prefix ? $name : $prefix.':'.$name;
    }

    private static function opening(string $opening, string $prefix): int
    {
        return \strlen($opening) + (self::NO_PREFIX === $prefix ? 0 : \strlen($prefix) + 1);
    }

    private function openTag(string $prefix): string
    {
        $tagLine = $this->line;
        $start = $this->position;
        $this->position += self::opening('<', $prefix);
        $name = $this->consumeName();

        if (self::BLOCK_TAG === $name || self::SLOT_TAG === $name) {
            return $this->openNamedBlock($prefix, $name);
        }

        // A component inside a component is the content of the outer one
        $output = $this->openDefaultBlock();

        $parentIndex = \count($this->stack) - 1;
        $inRow = self::COLUMN === $name && $parentIndex >= 0 && self::ROW === $this->stack[$parentIndex]['name']
            && !$this->stack[$parentIndex]['isBlock'];
        if ($inRow) {
            ++$this->stack[$parentIndex]['columns'];
            // Under a {% for %} or an {% if %} of the row: how many there are is known when it is rendered
            if ($this->controlDepth > $this->stack[$parentIndex]['controlDepth']) {
                $this->stack[$parentIndex]['dynamic'] = true;
            }
        }

        $attributes = $this->consumeAttributes();
        if ($inRow) {
            $this->stack[$parentIndex]['widths'][] = $this->staticClass($attributes);
        }
        $selfClosing = $this->consumeTagEnd($name);
        // Line breaks inside the tag go into the generated Twig tag, so the lines stay the same
        $newLines = str_repeat("\n", $this->line - $tagLine);

        $marker = null;
        $with = self::with($attributes);
        if (self::ROW === $name && !$selfClosing) {
            // The props with the number of its columns, when the Row is closed
            $marker = "\x00lp-columns-".\count($this->columnEntries)."\x00";
            $this->columnEntries[$marker] = $with;
            $with = $marker;
        }

        $output .= \sprintf(
            '{%% %s %s%s%s%s %%}',
            EmailComponentTokenParser::TAG,
            $this->stringLiteral($name),
            $this->places ? ' '.$this->stringLiteral(TagTrace::id($this->input, $start)) : '',
            $with,
            $newLines,
        );

        if ($selfClosing) {
            return $output.\sprintf('{%% %s %%}', EmailComponentTokenParser::END_TAG);
        }

        $this->stack[] = [
            'name' => $name,
            'prefix' => $prefix,
            'isBlock' => false,
            'inDefaultBlock' => false,
            'columns' => 0,
            'widths' => [],
            'marker' => $marker,
            'attributes' => $attributes,
            'controlDepth' => $this->controlDepth,
            'dynamic' => false,
        ];

        return $output;
    }

    /**
     * @param list<string> $entries
     */
    private static function with(array $entries): string
    {
        return [] === $entries ? '' : ' with { '.implode(', ', $entries).' }';
    }

    /**
     * @param list<string> $entries
     */
    private function hasEntry(array $entries, string $name): bool
    {
        foreach ($entries as $entry) {
            if (str_starts_with($entry, $this->stringLiteral($name).':')) {
                return true;
            }
        }

        return false;
    }

    /**
     * With {{ ...props }} what the tag has is known when it is rendered only.
     *
     * @param list<string> $entries
     */
    private static function hasSpread(array $entries): bool
    {
        return [] !== array_filter($entries, static fn (string $entry): bool => str_starts_with($entry, self::SPREAD));
    }

    private function openNamedBlock(string $prefix, string $name = self::BLOCK_TAG): string
    {
        $tag = self::tag($prefix, $name);
        $parent = $this->current();
        if (null === $parent || $parent['isBlock']) {
            throw $this->error(\sprintf('<%s> must be placed directly inside a component', $tag));
        }

        $blockName = null;
        $tagLine = $this->line;
        foreach ($this->consumeRawAttributes() as [$attribute, $value]) {
            if ('name' !== $attribute || null === $value || 1 !== preg_match(self::BLOCK_NAME_PATTERN, $value)) {
                throw $this->error(\sprintf('<%s> takes only a name="..." attribute with a valid block name', $tag));
            }
            $blockName = $value;
        }
        if (null === $blockName) {
            throw $this->error(\sprintf('<%s> requires a name="..." attribute', $tag));
        }
        if ($this->consumeTagEnd($name)) {
            throw $this->error(\sprintf('<%s> cannot be self-closing', $tag));
        }

        $output = $this->closeDefaultBlock();
        $this->stack[] = [
            'name' => $name,
            'prefix' => $prefix,
            'isBlock' => true,
            'inDefaultBlock' => false,
            'columns' => 0,
            'widths' => [],
            'marker' => null,
            'attributes' => [],
            'controlDepth' => $this->controlDepth,
            'dynamic' => false,
        ];

        return $output.\sprintf('{%% block %s%s %%}', $blockName, str_repeat("\n", $this->line - $tagLine)).$this->translationDomain;
    }

    private function closeTag(string $prefix): string
    {
        $this->position += self::opening('</', $prefix);
        $name = $this->consumeName();
        $this->skipWhitespace();
        if (!$this->check('>')) {
            throw $this->error(\sprintf('Expected ">" to close "</%s"', self::tag($prefix, $name)));
        }
        ++$this->position;

        $open = array_pop($this->stack);
        if (null === $open) {
            throw $this->error(\sprintf('Unexpected closing tag "</%s>"', self::tag($prefix, $name)));
        }
        if ($open['name'] !== $name || $open['prefix'] !== $prefix) {
            throw $this->error(\sprintf('Expected closing tag "</%s>", found "</%s>"', self::tag($open['prefix'], $open['name']), self::tag($prefix, $name)));
        }

        if ($open['isBlock']) {
            return '{% endblock %}';
        }
        // The columns of a loop or of a class of an expression: the Row counts them and reads their widths when it is
        // rendered
        if (null !== $open['marker'] && $open['columns'] > 0 && !$open['dynamic'] && !self::hasSpread($open['attributes']) && !\in_array(null, $open['widths'], true)
            && !$this->hasEntry($open['attributes'], self::COLUMNS_PROP)
        ) {
            $entries = [...$open['attributes'], $this->stringLiteral(self::COLUMNS_PROP).': '.$open['columns']];
            // The classes of the columns: the Row reads their widths and margin-left of the CSS, with the rules of its
            // class (.kpis .Column)
            if (!$this->hasEntry($open['attributes'], self::WIDTHS_PROP)) {
                $entries[] = $this->stringLiteral(self::WIDTHS_PROP).': ['.implode(', ', array_map(fn (string $class): string => $this->stringLiteral(self::CLASS_WIDTH.$class), $open['widths'])).']';
            }
            $this->columnEntries[$open['marker']] = self::with($entries);
        }

        return ($open['inDefaultBlock'] ? '{% endblock %}' : '')
            .\sprintf('{%% %s %%}', EmailComponentTokenParser::END_TAG);
    }

    /**
     * {% for %} and {% if %} open a level, {% endfor %} and {% endif %} close it.
     */
    private function countControl(string $tag): void
    {
        if (1 !== preg_match('/^\{%[-~]?\s*(\w+)/', $tag, $match)) {
            return;
        }
        if (\in_array($match[1], ['for', 'if'], true)) {
            ++$this->controlDepth;
        } elseif (\in_array($match[1], ['endfor', 'endif'], true)) {
            $this->controlDepth = max(0, $this->controlDepth - 1);
        }
    }

    /**
     * Content of a component outside <twig:block> goes into its "content" block:
     * a template that extends another one cannot have content outside blocks.
     */
    private function openDefaultBlock(): string
    {
        $index = \count($this->stack) - 1;
        if ($index < 0 || $this->stack[$index]['isBlock'] || $this->stack[$index]['inDefaultBlock']) {
            return '';
        }
        $this->stack[$index]['inDefaultBlock'] = true;

        return \sprintf('{%% block %s %%}', self::DEFAULT_BLOCK).$this->translationDomain;
    }

    /**
     * The default block opens before the indentation of the line of the first text, not after it: the content keeps
     * the indentation of all its lines, so <Markdown> removes the common one (its first line too).
     */
    private function openDefaultBlockBeforeIndentation(string $output): string
    {
        $block = $this->openDefaultBlock();
        if ('' === $block) {
            return $output;
        }
        $indentation = 1 === preg_match('/(?<=\n)[ \t]+$/', $output, $match) ? $match[0] : '';

        return substr($output, 0, \strlen($output) - \strlen($indentation)).$block.$indentation;
    }

    private function closeDefaultBlock(): string
    {
        $index = \count($this->stack) - 1;
        if ($index < 0 || !$this->stack[$index]['inDefaultBlock']) {
            return '';
        }
        $this->stack[$index]['inDefaultBlock'] = false;

        return '{% endblock %}';
    }

    /**
     * @return list<string> entries of a Twig hash: 'name': expression
     */
    private function consumeAttributes(): array
    {
        $entries = [];
        foreach ($this->consumeRawAttributes() as [$name, $value]) {
            if (self::SPREAD === $name) {
                $entries[] = self::SPREAD.'('.$value.')';

                continue;
            }
            if (str_starts_with($name, ':')) {
                $name = substr($name, 1);
                if (null === $value || '' === trim($value)) {
                    throw $this->error(\sprintf('Attribute ":%s" requires a Twig expression', $name));
                }
                $expression = '('.$value.')';
            } elseif (null === $value) {
                $expression = 'true';
            } else {
                $expression = $this->interpolate($value);
            }
            $entries[] = $this->stringLiteral($name).': '.$expression;
        }

        return $entries;
    }

    /**
     * @return list<array{string, ?string}> name and raw value, null for a name without a value
     */
    private function consumeRawAttributes(): array
    {
        $attributes = [];
        while (true) {
            $this->skipWhitespace();
            if ($this->position >= $this->length) {
                throw $this->error('Unexpected end of the template inside a <twig:...> tag');
            }
            if ($this->check('>') || $this->check('/>')) {
                return $attributes;
            }
            if ($this->check('{#')) {
                if (!str_ends_with($this->copyUntilAfter('#}'), '#}')) {
                    throw $this->error('A comment inside a <twig:...> tag is not closed');
                }

                continue;
            }
            if ($this->check('{{')) {
                $attributes[] = [self::SPREAD, $this->consumeSpread()];

                continue;
            }

            $start = $this->position;
            while ($this->position < $this->length
                && !ctype_space($this->input[$this->position])
                && !\in_array($this->input[$this->position], ['=', '>', '"', "'"], true)
                && !$this->check('/>')
                && !$this->check('{#')
            ) {
                ++$this->position;
            }
            $name = substr($this->input, $start, $this->position - $start);
            if ('' === $name) {
                throw $this->error(\sprintf('Unexpected "%s" inside a <twig:...> tag', $this->input[$this->position]));
            }

            $this->skipWhitespace();
            if (!$this->check('=')) {
                $attributes[] = [$name, null];

                continue;
            }
            ++$this->position;
            $this->skipWhitespace();

            $quote = $this->input[$this->position] ?? '';
            if ('"' !== $quote && "'" !== $quote) {
                throw $this->error($this->unquotedMessage($name));
            }
            ++$this->position;
            $end = strpos($this->input, $quote, $this->position);
            if (false === $end) {
                throw $this->error(\sprintf('The value of attribute "%s" is not closed', $name));
            }
            $value = substr($this->input, $this->position, $end - $this->position);
            $this->line += substr_count($value, "\n");
            $this->position = $end + 1;

            $attributes[] = [$name, $value];
        }
    }

    /**
     * {{ ...props }} → "props". Its "}}" is the one outside the brackets and the strings: {{ ...{a: {b: 1}} }}.
     */
    private function consumeSpread(): string
    {
        $depth = 0;
        $quote = null;
        for ($i = $this->position + 2; $i < $this->length; ++$i) {
            $char = $this->input[$i];
            if (null !== $quote) {
                if ('\\' === $char) {
                    ++$i;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif (0 === $depth && $this->startsWithAt($this->input, $i, '}}')) {
                $expression = trim(substr($this->input, $this->position + 2, $i - $this->position - 2));
                if (!str_starts_with($expression, self::SPREAD)) {
                    throw $this->error(\sprintf('"{{ %1$s }}" inside a <twig:...> tag: {{ ...%1$s }} gives the props of an array, :name="%1$s" one prop', $expression));
                }
                $expression = trim(substr($expression, \strlen(self::SPREAD)));
                if ('' === $expression) {
                    throw $this->error('"{{ ... }}" inside a <twig:...> tag requires an array: {{ ...props }}');
                }
                $this->copyTo($i + 2);

                return $expression;
            } elseif (str_contains('([{', $char)) {
                ++$depth;
            } elseif (str_contains(')]}', $char)) {
                --$depth;
            }
        }

        throw $this->error('"{{" is not closed inside a <twig:...> tag');
    }

    /**
     * width={{ w }} → how to write it: width="{{ w }}" or :width="w".
     */
    private function unquotedMessage(string $name): string
    {
        $rest = substr($this->input, $this->position, 200);
        $value = 1 === preg_match('/^\{\{(.*?)\}\}/s', $rest, $match)
            ? trim($match[1])
            : (1 === preg_match('/^[^\s>]+/', $rest, $match) ? rtrim($match[0], '/') : '');
        $prop = ltrim($name, ':');

        if (str_starts_with($rest, '{{')) {
            return \sprintf(
                'The value of attribute "%1$s" must be quoted: :%2$s="%3$s" gives the value as it is (a number, true, an array), %2$s="{{ %3$s }}" makes it a string',
                $name,
                $prop,
                $value,
            );
        }

        if (str_starts_with($name, ':')) {
            return \sprintf('The value of attribute "%1$s" must be quoted: %1$s="%2$s"', $name, $value);
        }

        return \sprintf(
            'The value of attribute "%1$s" must be quoted: %1$s="%2$s"; for true, false, numbers and arrays write :%3$s="%2$s"',
            $name,
            $value,
            $prop,
        );
    }

    /**
     * @return bool whether the tag is self-closing
     */
    private function consumeTagEnd(string $name): bool
    {
        if ($this->check('/>')) {
            $this->position += 2;

            return true;
        }
        if ($this->check('>')) {
            ++$this->position;

            return false;
        }

        throw $this->error(\sprintf('Expected ">" or "/>" to close "<twig:%s"', $name));
    }

    /**
     * Value of a static attribute as a Twig expression: text, {{ expr }} of Twig, aliases kept as text.
     */
    private function interpolate(string $value): string
    {
        $parts = [];
        $text = '';
        $offset = 0;
        $length = \strlen($value);

        while ($offset < $length) {
            if (str_starts_with(substr($value, $offset, 2), '{{')) {
                $end = strpos($value, '}}', $offset + 2);
                if (false === $end) {
                    throw $this->error('"{{" is not closed in an attribute value');
                }
                if ('' !== $text) {
                    $parts[] = $this->trusted($text);
                    $text = '';
                }
                $parts[] = '('.trim(substr($value, $offset + 2, $end - $offset - 2)).')';
                $offset = $end + 2;
            } elseif ($this->startsWithAt($value, $offset, $this->aliases->variable[0])) {
                [$substitution, $offset] = $this->variableAlias($value, $offset);
                $text .= $substitution;
            } elseif ($this->startsWithAt($value, $offset, $this->aliases->block[0])) {
                [$substitution, $offset] = $this->blockAlias($value, $offset);
                $text .= $substitution;
            } else {
                $text .= $value[$offset];
                ++$offset;
            }
        }

        if ('' !== $text || [] === $parts) {
            $parts[] = $this->trusted($text);
        }

        // The template and the data joined: the data is neutralized for the template engine (DataEscaper)
        return 1 === \count($parts) ? $parts[0] : 'email_concat('.implode(', ', $parts).')';
    }

    /**
     * A string of the template: printed as it is, while the data is escaped for the template engine of the e-mail.
     */
    private function trusted(string $text): string
    {
        return 'email_trust('.$this->stringLiteral($text).')';
    }

    private function consumeVariableAlias(): string
    {
        [$substitution, $this->position] = $this->variableAlias($this->input, $this->position);
        $this->line += substr_count($substitution, "\n");

        return $substitution;
    }

    private function consumeBlockAlias(): string
    {
        [$substitution, $this->position] = $this->blockAlias($this->input, $this->position);
        $this->line += substr_count($substitution, "\n");

        return $substitution;
    }

    /**
     * [[Name|[[Fallback]]]] → {{Name|{{Fallback}}}}: simple substitutions may be nested.
     *
     * @return array{string, int} the substitution and the offset after the alias
     */
    private function variableAlias(string $code, int $offset): array
    {
        [$open, $close] = $this->aliases->variable;
        $result = '';
        $depth = 0;
        $length = \strlen($code);

        while ($offset < $length) {
            if ($this->startsWithAt($code, $offset, $open)) {
                ++$depth;
                $result .= SubstitutionAliases::VARIABLE[0];
                $offset += \strlen($open);
            } elseif ($this->startsWithAt($code, $offset, $close)) {
                --$depth;
                $result .= SubstitutionAliases::VARIABLE[1];
                $offset += \strlen($close);
                if (0 === $depth) {
                    return [$result, $offset];
                }
            } else {
                $result .= $code[$offset];
                ++$offset;
            }
        }

        throw $this->error(\sprintf('"%s" is not closed with "%s"', $open, $close));
    }

    /**
     * @return array{string, int} the tag and the offset after the alias
     */
    private function blockAlias(string $code, int $offset): array
    {
        [$open, $close] = $this->aliases->block;
        $end = strpos($code, $close, $offset + \strlen($open));
        if (false === $end) {
            throw $this->error(\sprintf('"%s" is not closed with "%s"', $open, $close));
        }
        $inner = substr($code, $offset + \strlen($open), $end - $offset - \strlen($open));

        return [SubstitutionAliases::BLOCK[0].$inner.SubstitutionAliases::BLOCK[1], $end + \strlen($close)];
    }

    private function verbatim(string $text): string
    {
        // "endverbatim" inside the text would end the verbatim block too early
        if (1 === preg_match(self::VERBATIM_CLOSE_PATTERN, $text)) {
            throw $this->error('A substitution cannot contain "endverbatim"');
        }

        return '{% verbatim %}'.$text.'{% endverbatim %}';
    }

    private function copyVerbatim(): string
    {
        if (1 !== preg_match(self::VERBATIM_CLOSE_PATTERN, $this->input, $m, \PREG_OFFSET_CAPTURE, $this->position)) {
            throw $this->error('"verbatim" is not closed');
        }
        $end = $m[0][1] + \strlen($m[0][0]);

        return $this->copyTo($end);
    }

    private function copyUntilAfter(string $needle): string
    {
        $end = strpos($this->input, $needle, $this->position + 2);

        // Not closed: Twig reports it with the right line
        return $this->copyTo(false === $end ? $this->length : $end + \strlen($needle));
    }

    private function copyTo(int $end): string
    {
        $text = substr($this->input, $this->position, $end - $this->position);
        $this->line += substr_count($text, "\n");
        $this->position = $end;

        return $text;
    }

    private function consumeName(): string
    {
        if (1 !== preg_match(self::NAME_PATTERN, $this->input, $m, 0, $this->position)) {
            throw $this->error('Expected a component name after "<twig:"');
        }
        $this->position += \strlen($m[0]);

        return $m[0];
    }

    private function skipWhitespace(): void
    {
        while ($this->position < $this->length && ctype_space($this->input[$this->position])) {
            if ("\n" === $this->input[$this->position]) {
                ++$this->line;
            }
            ++$this->position;
        }
    }

    private function check(string $needle): bool
    {
        return $this->startsWithAt($this->input, $this->position, $needle);
    }

    private function startsWithAt(string $haystack, int $offset, string $needle): bool
    {
        $length = \strlen($needle);

        return $offset + $length <= \strlen($haystack) && 0 === substr_compare($haystack, $needle, $offset, $length);
    }

    /**
     * @return array{name: string, prefix: string, isBlock: bool, inDefaultBlock: bool, columns: int, widths: list<?string>, marker: ?string, attributes: list<string>, controlDepth: int, dynamic: bool}|null
     */
    private function current(): ?array
    {
        return $this->stack[\count($this->stack) - 1] ?? null;
    }

    /**
     * The class="..." of a column: '' without it, null when it is an expression, has Twig inside or may be in a spread.
     *
     * @param list<string> $attributes
     */
    private function staticClass(array $attributes): ?string
    {
        if (self::hasSpread($attributes)) {
            return null;
        }
        $prefix = $this->stringLiteral('class').': ';
        foreach ($attributes as $entry) {
            if (!str_starts_with($entry, $prefix)) {
                continue;
            }
            if (1 !== preg_match("/^email_trust\\('((?:[^'\\\\]|\\\\.)*)'\\)$/", substr($entry, \strlen($prefix)), $match)) {
                return null;
            }

            return trim(stripcslashes($match[1]));
        }

        return '';
    }

    private function stringLiteral(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }

    private function error(string $message): SyntaxError
    {
        return new SyntaxError($message, $this->line, $this->source);
    }

    /**
     * @return array{name: string, prefix: string, isBlock: bool, inDefaultBlock: bool, columns: int, widths: list<?string>, marker: ?string, attributes: list<string>, controlDepth: int, dynamic: bool}|null
     */
    private function lastOpenTag(): ?array
    {
        return array_pop($this->stack);
    }
}

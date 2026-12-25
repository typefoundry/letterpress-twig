<?php

namespace Typefoundry\Letterpress\Twig\Ide;

use Twig\Loader\FilesystemLoader;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Component\PropsResolver;
use Typefoundry\Letterpress\Components\Main\Row;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Theme\Themes;
use Typefoundry\Letterpress\Twig\ComponentPreLexer;

/**
 * The components as web-types (https://github.com/JetBrains/web-types): PhpStorm and the other JetBrains IDEs
 * complete <twig:Button>, its props, and show the description of the component and its template.
 *
 * The description of a component is the first {#- ... #} comment of its template, its props are its {% props %}
 * or the arguments of mount() and the public properties of its class (mobilePadding as mobile:padding). With the
 * themes, the variants of a component are attributes without a value and the colour props get the colour tokens.
 */
final class WebTypesGenerator
{
    /** The props that take a colour token of the theme */
    private const COLOR_PROPS = ['background', 'color', 'darkBackground', 'darkColor', 'darkBorder', 'border'];

    /** The props the template engine sets, not the template: not completed */
    private const SET_FOR_YOU = [Row::class => ['widths', 'offsets', 'mobileWidths']];

    private const SCHEMA = 'https://raw.githubusercontent.com/JetBrains/web-types/master/schema/web-types.json';

    /** The links of the descriptions open the file in the IDE: the URI scheme of the JetBrains IDEs */
    private const IDE_NAVIGATE = 'jetbrains://php-storm/navigate/reference';

    /**
     * @param list<string> $prefixes of the tags: ["twig"] for <twig:Button>
     */
    public function __construct(
        private readonly ComponentRegistry $registry,
        private readonly ComponentContextFactory $contextFactory,
        private readonly FilesystemLoader $loader,
        private readonly array $prefixes = ['twig'],
        private readonly ?Themes $themes = null,
    ) {
    }

    /**
     * @param string      $baseDirectory the paths of the templates are relative to it: the directory of the web-types file
     * @param string|null $ideProject    the name of the project in the IDE, its root the base directory: the class and
     *                                   the template in the description are links that open them in the IDE
     *
     * @return array<string, mixed> the web-types document
     */
    public function generate(string $baseDirectory, string $version = '1.0.0', ?string $ideProject = null): array
    {
        return [
            '$schema' => self::SCHEMA,
            'name' => 'letterpress',
            'version' => $version,
            'description-markup' => 'markdown',
            'contributions' => ['html' => ['elements' => $this->elements($baseDirectory, $this->prefixes, $ideProject)]],
        ];
    }

    /**
     * The tags without a prefix, as in JSX: <Button>, <Ui:Alert>. A file of their own: they are a "framework" of
     * the .twig files whose element names are case-sensitive, so <Button> does not take the place of <button>.
     *
     * @return array<string, mixed> the web-types document
     */
    public function generateBare(string $baseDirectory, string $version = '1.0.0', ?string $ideProject = null): array
    {
        return [
            '$schema' => self::SCHEMA,
            'name' => 'letterpress-bare',
            'version' => $version,
            'framework' => 'letterpress',
            'framework-config' => [
                'enable-when' => ['file-extensions' => ['twig']],
                'canonical-names' => ['/html/elements' => 'as-is'],
            ],
            'description-markup' => 'markdown',
            'contributions' => ['html' => ['elements' => $this->elements($baseDirectory, [ComponentPreLexer::NO_PREFIX], $ideProject)]],
        ];
    }

    /**
     * @param list<string> $prefixes
     *
     * @return list<array<string, mixed>>
     */
    private function elements(string $baseDirectory, array $prefixes, ?string $ideProject): array
    {
        $elements = [];
        foreach ($this->componentNames() as $name) {
            $metadata = $this->registry->get($name);
            $file = $this->file($metadata->template);
            $source = null !== $file ? (string) file_get_contents($file) : '';
            $classSource = null !== $metadata->class ? self::classSource($metadata->class) : null;

            $props = null !== $metadata->class ? $this->classProps($name, $metadata->class) : self::templateProps($source);
            $description = $this->description($metadata->template, $metadata->class, $source, $file, $classSource, $baseDirectory, $ideProject);

            foreach ($prefixes as $prefix) {
                $element = [
                    'name' => ComponentPreLexer::NO_PREFIX === $prefix ? $name : $prefix.':'.$name,
                    'description' => $description,
                    'attributes' => [...self::attributes($props, $this->colorTokens()), ...$this->variantAttributes($name, $props), ...self::defaultsAttributes()],
                ];
                // The declaration of the tag: the PHP class of the component, its template for an anonymous one.
                // PhpStorm 2026.2 resolves such a source to JavaScript only: Ctrl+click is for the IDEs that read more
                if (null !== $classSource) {
                    $element['source'] = ['file' => self::relativePath($classSource[0], $baseDirectory), 'offset' => $classSource[1]];
                } elseif (null !== $file) {
                    $element['source'] = ['file' => self::relativePath($file, $baseDirectory), 'offset' => 0];
                }
                $elements[] = $element;
            }
        }
        // <Slot name="footer">: a named part of the content of a component, {{ slots.footer }} in its template
        foreach ($prefixes as $prefix) {
            $elements[] = [
                'name' => ComponentPreLexer::NO_PREFIX === $prefix ? ComponentPreLexer::SLOT_TAG : $prefix.':'.ComponentPreLexer::SLOT_TAG,
                'description' => 'A named part of the content of a component: <code>{{ slots.footer }}</code> in its template.',
                'attributes' => [['name' => 'name', 'required' => true, 'description' => 'The name of the slot', 'value' => ['kind' => 'plain', 'type' => 'string', 'required' => true]]],
            ];
        }

        return $elements;
    }

    /**
     * The built-in components, the registered ones and the anonymous templates of the main namespace.
     *
     * @return list<string>
     */
    private function componentNames(): array
    {
        $names = [...BuiltinComponents::names(), ...array_keys($this->registry->all())];

        $directory = trim($this->registry->getAnonymousTemplateDirectory(), '/');
        foreach ($this->loader->getPaths() as $path) {
            $root = $path.'/'.$directory;
            if (!is_dir($root)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (str_ends_with($file->getFilename(), '.html.twig')) {
                    $names[] = str_replace('/', ':', substr($file->getPathname(), \strlen($root) + 1, -\strlen('.html.twig')));
                }
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * The file of a class and the offset of its "class Name" declaration.
     *
     * @param class-string $class
     *
     * @return array{string, int}|null
     */
    private static function classSource(string $class): ?array
    {
        $reflection = new \ReflectionClass($class);
        $file = $reflection->getFileName();
        if (false === $file) {
            return null;
        }
        $source = (string) file_get_contents($file);
        $offset = preg_match('/\bclass\s+'.preg_quote($reflection->getShortName(), '/').'\b/', $source, $match, \PREG_OFFSET_CAPTURE) ? $match[0][1] : 0;

        return [$file, $offset];
    }

    private function file(string $template): ?string
    {
        try {
            $path = $this->loader->getSourceContext($template)->getPath();
        } catch (\Twig\Error\LoaderError) {
            return null;
        }

        return '' !== $path ? $path : null;
    }

    /**
     * @param class-string|null       $class
     * @param array{string, int}|null $classSource the file of the class and the offset of its declaration
     */
    private function description(string $template, ?string $class, string $source, ?string $file, ?array $classSource, string $baseDirectory, ?string $ideProject): string
    {
        $lines = [];
        if (1 === preg_match('/^\s*\{#-?(.*?)-?#\}/s', $source, $match)) {
            $lines[] = self::docComment($match[1]);
        } elseif ('' === $source && null !== $class && is_a($class, RendersHtml::class, true)) {
            // Written in PHP: its documentation is the comment of its class
            $lines[] = self::docComment(self::classComment($class));
        }
        if ('' !== $template) {
            $lines[] = '';
            $path = null !== $file ? self::relativePath($file, $baseDirectory) : null;
            $link = null !== $file ? self::ideLink($ideProject, $file, 0, $baseDirectory) : null;
            $lines[] = '**Template:** `'.$template.'`'.match (true) {
                null !== $link => ' ([`'.$path.'`]('.$link.'))',
                null !== $path => ' ('.$path.')',
                default => '',
            };
        }
        if (null !== $class) {
            $link = null !== $classSource ? self::ideLink($ideProject, $classSource[0], $classSource[1], $baseDirectory) : null;
            $lines[] = '';
            $lines[] = '**Class:** '.(null !== $link ? '[`'.$class.'`]('.$link.')' : '`'.$class.'`');
        }
        if (BuiltinComponents::isBuiltinClass($class)) {
            $lines[] = '';
            $lines[] = '_Built-in component of Letterpress._';
        }

        return trim(implode("\n", $lines));
    }

    /**
     * The comment of a class without "/**", " * " and the lines about the class itself.
     *
     * @param class-string $class
     */
    private static function classComment(string $class): string
    {
        $comment = (string) (new \ReflectionClass($class))->getDocComment();
        $lines = [];
        foreach (preg_split('/\R/u', $comment) ?: [] as $line) {
            $line = (string) preg_replace('#^\s*(?:/\*\*|\*/|\* ?)#', '', $line);
            if (str_starts_with($line, 'A built-in component:') || str_starts_with($line, 'A component of the application with the same name')) {
                continue;
            }
            $lines[] = $line;
        }

        return trim(implode("\n", $lines));
    }

    /**
     * The comment of a template as Markdown: "<twig:Button ...>" in it is code.
     */
    private static function docComment(string $comment): string
    {
        $lines = array_map('rtrim', explode("\n", $comment));
        $indent = null;
        foreach ($lines as $line) {
            if ('' !== trim($line)) {
                $indent = min($indent ?? \PHP_INT_MAX, \strlen($line) - \strlen(ltrim($line)));
            }
        }
        $text = trim(implode("\n", array_map(static fn (string $line): string => substr($line, (int) $indent), $lines)));

        return (string) preg_replace('/(<[A-Z][^>]*>)/', '`$1`', $text);
    }

    /**
     * The props of a component with a class: its public properties with their defaults, the arguments of mount().
     *
     * @param class-string $class
     *
     * @return array<string, array{default: ?string, bool: bool}>
     */
    private function classProps(string $name, string $class): array
    {
        $reflection = new \ReflectionClass($class);
        $props = [];
        // The look of a built-in component is CSS: its tag has no such props
        $hidden = [...BuiltinComponents::lookProps($class), ...(self::SET_FOR_YOU[$class] ?? [])];
        foreach ($this->contextFactory->classProps($name) ?? [] as $prop => $isBool) {
            if (\in_array($prop, $hidden, true)) {
                continue;
            }
            $default = null;
            if ($reflection->hasProperty($prop) && $reflection->getProperty($prop)->hasDefaultValue()) {
                $default = self::twigValue($reflection->getProperty($prop)->getDefaultValue());
            } elseif ($reflection->hasMethod('mount')) {
                foreach ($reflection->getMethod('mount')->getParameters() as $parameter) {
                    if ($parameter->getName() === $prop && $parameter->isDefaultValueAvailable()) {
                        $default = self::twigValue($parameter->getDefaultValue());
                    }
                }
            }
            $props[$prop] = ['default' => $default, 'bool' => $isBool];
        }

        return $props;
    }

    /**
     * A PHP value as in a Twig template: 'en', 16, false, null, [].
     */
    private static function twigValue(mixed $value): string
    {
        return match (true) {
            \is_string($value) => "'".addcslashes($value, "'")."'",
            \is_bool($value) => $value ? 'true' : 'false',
            null === $value => 'null',
            \is_array($value) => [] === $value ? '[]' : (string) json_encode($value),
            default => (string) $value,
        };
    }

    /**
     * {% props label, tone = 'neutral' %} → label: no default, tone: 'neutral'.
     *
     * @return array<string, array{default: ?string, bool: bool}>
     */
    private static function templateProps(string $source): array
    {
        if (1 !== preg_match('/\{%-?\s*props\s+(.*?)\s*-?%\}/s', $source, $match)) {
            return [];
        }

        $props = [];
        foreach (self::splitTopLevel($match[1]) as $declaration) {
            [$name, $default] = array_map('trim', explode('=', $declaration, 2)) + [1 => null];
            if ('' === $name) {
                continue;
            }
            $props[$name] = ['default' => $default, 'bool' => \in_array($default, ['true', 'false'], true)];
        }

        return $props;
    }

    /**
     * "a, b = [1, 2], c = 'x, y'" → ["a", "b = [1, 2]", "c = 'x, y'"].
     *
     * @return list<string>
     */
    private static function splitTopLevel(string $list): array
    {
        $parts = [];
        $depth = 0;
        $quote = null;
        $current = '';
        for ($i = 0, $length = \strlen($list); $i < $length; ++$i) {
            $char = $list[$i];
            if (null !== $quote) {
                $quote = $char === $quote && '\\' !== ($list[$i - 1] ?? '') ? null : $quote;
            } elseif ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif (str_contains('([{', $char)) {
                ++$depth;
            } elseif (str_contains(')]}', $char)) {
                --$depth;
            } elseif (',' === $char && 0 === $depth) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $parts[] = trim($current);

        return array_values(array_filter($parts, static fn (string $part): bool => '' !== $part));
    }

    /**
     * @param array<string, array{default: ?string, bool: bool}> $props
     * @param list<string>                                       $colorTokens the color tokens of the themes
     *
     * @return list<array<string, mixed>>
     */
    private static function attributes(array $props, array $colorTokens = []): array
    {
        $attributes = [];
        foreach ($props as $propName => $prop) {
            // mobilePadding of the class is mobile:padding in the template
            $name = PropsResolver::templateName((string) $propName);
            $default = null !== $prop['default'] ? 'Default: `'.$prop['default'].'`.' : 'Required.';
            $isColor = !$prop['bool'] && [] !== $colorTokens && \in_array($propName, self::COLOR_PROPS, true);
            $attribute = [
                'name' => $name,
                'description' => $prop['bool'] ? 'Without a value it is true. '.$default : ($isColor ? 'A color token of the theme or a CSS color. ' : 'A string. ').$default,
                'required' => null === $prop['default'] && !$prop['bool'],
                'value' => $prop['bool'] ? ['required' => false] : ['kind' => 'plain', 'type' => 'string'],
            ];
            // On by default: it is written to turn it off, <Row nostack>. The IDE completes it, and the prop leads to it
            $off = $prop['bool'] && 'true' === $prop['default'] && !str_contains($name, ':') && !isset($props['no'.$name]) ? 'no'.$name : null;
            if (null !== $off) {
                $attribute['description'] = 'On by default, `'.$off.'` turns it off.';
            }
            // The tokens as values: completion, and background="soft" is not taken for the file of the HTML attribute
            if ($isColor) {
                $attribute['values'] = array_map(static fn (string $token): array => ['name' => $token], $colorTokens);
            }
            $attributes[] = $attribute;
            if (null !== $off) {
                $attributes[] = [
                    'name' => $off,
                    'description' => 'Turns `'.$name.'` off, the same as `'.$name.'="false"`.',
                    'required' => false,
                    'value' => ['required' => false],
                ];
            }
            $attributes[] = [
                'name' => ':'.$name,
                'description' => 'A Twig expression: `:'.$name.'="user.name"`. '.$default,
                'value' => ['kind' => 'expression', 'type' => 'any'],
            ];
        }

        return $attributes;
    }

    /**
     * The variants of the themes for the component, its own and the ones of every component ('*'): each one an
     * attribute without a value, <Container sheet attached>; variant="..." for an expression.
     *
     * @param array<string, array{default: ?string, bool: bool}> $props
     *
     * @return list<array<string, mixed>>
     */
    private function variantAttributes(string $component, array $props): array
    {
        if (null === $this->themes || isset($props['variant'])) {
            return [];
        }
        $variants = [];
        foreach ($this->themes->names() as $theme) {
            $themeVariants = $this->themes->get($theme)->variants;
            foreach ([...$themeVariants[PropsResolver::ANY] ?? [], ...$themeVariants[$component] ?? []] as $variant => $set) {
                // A variant named as a prop is the prop
                if (!isset($props[(string) $variant])) {
                    $variants[(string) $variant] ??= '`'.json_encode($set, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE).'` ('.$theme.')';
                }
            }
        }
        if ([] === $variants) {
            return [];
        }
        ksort($variants);

        $list = implode(', ', array_map(static fn (string $name): string => '`'.$name.'`', array_keys($variants)));

        $attributes = [];
        foreach ($variants as $name => $set) {
            $attributes[] = [
                'name' => $name,
                'description' => 'A variant of the theme, a set of props: '.$set.'.',
                'required' => false,
                'value' => ['required' => false],
            ];
        }

        return [
            ...$attributes,
            [
                'name' => 'variant',
                'description' => 'The variants by name, separated by spaces, as the attributes without a value: '.$list.'.',
                'required' => false,
                'value' => ['kind' => 'plain', 'type' => 'string'],
                'values' => array_map(static fn (string $name, string $set): array => ['name' => $name, 'description' => $set], array_keys($variants), $variants),
            ],
            [
                'name' => ':variant',
                'description' => 'A Twig expression: `:variant="compact ? \'sheet\' : \'\'"`. The variants: '.$list.'.',
                'value' => ['kind' => 'expression', 'type' => 'any'],
            ],
        ];
    }

    /**
     * defaults="Button: big; Text: muted": the variants or props of the components inside, any component.
     *
     * @return list<array<string, mixed>>
     */
    private static function defaultsAttributes(): array
    {
        return [
            [
                'name' => PropsResolver::DEFAULTS,
                'description' => 'The variants of the components inside: `defaults="Button: big outline; Text: muted"`.',
                'required' => false,
                'value' => ['kind' => 'plain', 'type' => 'string'],
            ],
            [
                'name' => ':'.PropsResolver::DEFAULTS,
                'description' => 'The props or variants of the components inside: `:defaults="{Button: \'big\', Text: {color: \'muted\'}}"`.',
                'value' => ['kind' => 'expression', 'type' => 'any'],
            ],
        ];
    }

    /**
     * The colour tokens of all the themes: primary, surface, soft...
     *
     * @return list<string>
     */
    private function colorTokens(): array
    {
        if (null === $this->themes) {
            return [];
        }
        $tokens = [];
        foreach ($this->themes->names() as $theme) {
            $tokens += array_fill_keys(array_map('strval', array_keys($this->themes->get($theme)->colors)), true);
        }
        $tokens = array_keys($tokens);
        sort($tokens);

        return $tokens;
    }

    /**
     * jetbrains://php-storm/navigate/reference?project=app&path=src/Button.php:12: a link of the description that
     * opens the file at the line of the offset in the IDE (the JetBrains Toolbox or the daemon of the IDE takes it).
     * Null without a project or for a file outside of it.
     */
    private static function ideLink(?string $project, string $file, int $offset, string $baseDirectory): ?string
    {
        if (null === $project || '' === $project) {
            return null;
        }
        $path = self::relativePath($file, $baseDirectory);
        if (!str_starts_with($path, './')) {
            return null;
        }
        // The line counts from 0
        $line = $offset > 0 ? substr_count((string) file_get_contents($file), "\n", 0, $offset) : 0;
        $path = implode('/', array_map('rawurlencode', explode('/', substr($path, 2))));

        return self::IDE_NAVIGATE.'?project='.rawurlencode($project).'&path='.$path.':'.$line;
    }

    private static function relativePath(string $path, string $baseDirectory): string
    {
        $path = (string) (realpath($path) ?: $path);
        $base = rtrim((string) (realpath($baseDirectory) ?: $baseDirectory), '/').'/';
        if (str_starts_with($path, $base)) {
            return './'.substr($path, \strlen($base));
        }
        // A path repository of Composer beside the project: the IDE sees it through its link in vendor/
        foreach (glob($base.'vendor/*/*', \GLOB_ONLYDIR) ?: [] as $link) {
            if (is_link($link) && str_starts_with($path, realpath($link).'/')) {
                return './'.substr($link, \strlen($base)).substr($path, \strlen((string) realpath($link)));
            }
        }

        return $path;
    }
}

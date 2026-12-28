<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\Markup;
use Twig\Template;
use Twig\TemplateWrapper;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Component\PropsChecker;
use Typefoundry\Letterpress\Component\PropsPipeline;
use Typefoundry\Letterpress\Component\PropsResolver;
use Typefoundry\Letterpress\Components\Main\Html;
use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Css\Stylesheets;
use Typefoundry\Letterpress\Highlight\CodeHighlighter;
use Typefoundry\Letterpress\Infrastructure\Markdown\MarkdownRenderer;
use Typefoundry\Letterpress\Inspection\Lint\WarningCollector;
use Typefoundry\Letterpress\Inspection\Profile\ComponentProfiler;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Rendering\Sizes;
use Typefoundry\Letterpress\Rendering\Stack;
use Typefoundry\Letterpress\Rendering\TagTrace;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\Syntax\SubstitutionWriter;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\CurrentTheme;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * <…> components of the e-mail Twig environment:
 * - the substitutions of the mail service in the syntax of the e-mail: email_substitution('Name', 'customer'),
 *   email_unsubscribe_url(); the escaping of the data (DataEscaper);
 * - the theme: the "email_theme" variable;
 * - for the built-in components: the sizes of the layout (Sizes), email_warn() (WarningCollector),
 *   email_markdown() (MarkdownRenderer).
 */
final class EmailComponentExtension extends AbstractExtension implements GlobalsInterface
{
    public const THEME_VARIABLE = 'email_theme';

    /** Context variable with the name of the component whose template is rendered */
    public const COMPONENT_VARIABLE = '__email_component';

    /** Context variable with the classes of the components around, the closest last: .list .card of the stylesheets */
    private const CLASSES_VARIABLE = '__email_classes';

    /** Context variable with the template engine of the e-mail, set by EmailRenderer::render() */
    public const SYNTAX_VARIABLE = 'email_syntax';

    /** Context variables of the layout, set by the components for their body: RenderContext::CONTENT_WIDTH, ROW, GRID, COLOR, ALIGN */
    private const INHERITED_VARIABLES = [
        RenderContext::CONTENT_WIDTH => '__email_content_width',
        RenderContext::ROW => '__email_row',
        RenderContext::GRID => '__email_grid',
        RenderContext::DEFAULTS => '__email_defaults',
        RenderContext::COLOR => '__email_color',
        RenderContext::ALIGN => '__email_align',
        RenderContext::IN_VML => '__email_in_vml',
        RenderContext::LANGUAGE => '__email_language',
        RenderContext::STACK => '__email_stack',
    ];

    /** The output of these functions is escaped by them: safe for every strategy */
    private const SAFE = ['is_safe' => ['all']];

    private readonly PropsChecker $propsChecker;

    /** The props of a component, as every adapter resolves and checks them */
    private readonly PropsPipeline $propsPipeline;

    private readonly ComponentProfiler $componentProfiler;

    private readonly TagTrace $tagTrace;

    private readonly Themes $themes;

    /** @var \WeakMap<Environment, TemplateWrapper> */
    private \WeakMap $childrenTemplates;

    /** The classes of the stylesheets of the application that are box props */
    private ?CssClassProps $cssClasses = null;

    /** The classes of the CSS frameworks (Tailwind) on a box are its props, by the CSS they make of them */
    private ?\Closure $frameworks = null;

    /** The stylesheets the e-mail being built adds for itself: <Style href="..."> */
    private ?Stylesheets $stylesheets = null;

    /** @var list<array<string, mixed>> the contexts of the bodies of the components rendered in PHP, the innermost last */
    private array $layouts = [];

    /** The object of the next component, printed by {{ block }}: not made of the props */
    private ?object $object = null;

    /** The <Html> of the e-mail being rendered: its theme, its template engine, its UTM parameters */
    private ?Html $html = null;

    public function __construct(
        private readonly ComponentContextFactory $componentContextFactory,
        Theme|Themes $theme = new Theme(),
        private readonly DataEscaper $dataEscaper = new DataEscaper(),
        private readonly WarningCollector $warnings = new WarningCollector(),
        private readonly MarkdownRenderer $markdownRenderer = new MarkdownRenderer(),
    ) {
        $this->componentProfiler = new ComponentProfiler();
        $this->tagTrace = new TagTrace();
        $this->themes = Themes::of($theme);
        $this->propsPipeline = new PropsPipeline($this->themes, $this->warnings);
        $this->propsChecker = $this->propsPipeline->checker();
        $this->childrenTemplates = new \WeakMap();
    }

    /**
     * The stylesheets of the application: their classes that are box props (.step-card { padding: 12px }) work as
     * the props on a box. EmailRenderer gives the ones of its FileCssProvider.
     */
    public function setCssClassProps(?CssClassProps $cssClasses): void
    {
        $this->cssClasses = $cssClasses;
        $this->propsPipeline->setCssClassProps($cssClasses);
    }

    /**
     * The CSS frameworks of the e-mails (Tailwind): their classes on a box are the props, by the CSS they make of
     * them (p-8, p-md, an @utility).
     *
     * @param iterable<mixed> $cssProviders the CSS providers: the frameworks among them
     */
    public function setCssFrameworks(iterable $cssProviders): void
    {
        $this->frameworks = PropsResolver::frameworks($cssProviders);
        $this->propsPipeline->setFrameworks($this->frameworks);
    }

    /**
     * The stylesheets of the e-mail being built, given to <Style href="...">: EmailRenderer empties them before
     * each e-mail, inlines them and keys its cache by them.
     */
    public function setStylesheets(?Stylesheets $stylesheets): void
    {
        $this->stylesheets = $stylesheets;
        $this->cssClasses?->setStylesheets($stylesheets);
    }

    /**
     * The component of a context made by createComponentContext(), when it writes its HTML in PHP.
     *
     * @param array<string, mixed> $context
     *
     * @internal
     */
    public function phpComponent(array $context): ?RendersHtml
    {
        $name = $context[self::COMPONENT_VARIABLE] ?? null;
        if (!\is_string($name)) {
            return null;
        }
        $class = $this->componentContextFactory->getMetadata($name)->class;
        if (null === $class || !is_a($class, RendersHtml::class, true)) {
            return null;
        }
        // A built-in component is "component" in its context, the one of the application "this"
        $component = BuiltinComponents::isBuiltinClass($class) ? ($context['component'] ?? null) : ($context['this'] ?? null);

        return $component instanceof RendersHtml ? $component : null;
    }

    /**
     * The parent of the body of a component rendered in PHP: the body alone, its children.
     *
     * @internal
     */
    public function childrenTemplate(Environment $twig): TemplateWrapper
    {
        return $this->childrenTemplates[$twig] ??= $twig->createTemplate('{% block content %}{% endblock %}', '__email_children');
    }

    /**
     * Called by the compiled EmailComponentNode for a component rendered in PHP.
     *
     * @param array<string, mixed>                   $context of createComponentContext()
     * @param \Closure(array<string, mixed>): string $body    renders the body with a context
     * @param string|null                            $place   of its tag: TagTrace::id()
     *
     * @internal
     */
    public function renderPhpComponent(RendersHtml $component, array $context, \Closure $body, ?string $place = null): string
    {
        $layout = [];
        foreach (self::INHERITED_VARIABLES as $name => $variable) {
            $layout[$name] = $context[$variable] ?? null;
        }
        $class = $component::class;
        if ($component instanceof Html) {
            $this->html = $component;
        }
        $children = function (array $changes) use ($context, $body, $class): string {
            // The components inside this one are not in the stack of the box around, unless it is transparent
            if (!\array_key_exists(RenderContext::STACK, $changes) && !Stack::keepsStack($class)) {
                $changes[RenderContext::STACK] = null;
            }
            foreach (self::INHERITED_VARIABLES as $name => $variable) {
                if (\array_key_exists($name, $changes)) {
                    $context[$variable] = $changes[$name];
                }
            }

            // {{ content }} of a component printed in this body takes its layout (Slot)
            $this->layouts[] = $context;
            try {
                return $body($context);
            } finally {
                array_pop($this->layouts);
            }
        };
        $attributes = $context['attributes'] ?? null;

        $html = $component->render(new RenderContext(
            (string) $context[self::COMPONENT_VARIABLE],
            $attributes instanceof ComponentAttributes ? $attributes : new ComponentAttributes(),
            $this->themes->current(),
            $this->dataEscaper,
            $this->warnings,
            $layout,
            $children,
            self::syntaxOrNull($context),
            $this->markdownRenderer,
            $this->stylesheets,
            $this->frameworks,
        ));

        // The gap of the box around above it
        return Stack::before($class, $layout[RenderContext::STACK], $component).$this->tagTrace->mark($html, $place);
    }

    /**
     * Called by the compiled EmailComponentNode with what the template of a component prints.
     *
     * @param iterable<scalar|\Stringable|null> $output
     * @param string|null                       $place  of its tag: TagTrace::id()
     *
     * @return iterable<scalar|\Stringable|null>
     *
     * @internal
     */
    public function traced(iterable $output, ?string $place): iterable
    {
        if (null === $place || !$this->tagTrace->isOn()) {
            return $output;
        }
        // Without "use_yield" the nodes of an extension of the application may echo
        $level = ob_get_level();
        ob_start();
        try {
            foreach ($output as $data) {
                echo $data;
            }

            return [$this->tagTrace->mark((string) ob_get_clean(), $place)];
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    /**
     * Shows which tag has made which element, for the preview.
     */
    public function getTagTrace(): TagTrace
    {
        return $this->tagTrace;
    }

    /**
     * {{ value }}: the data escaped, a component of the application rendered.
     *
     * @internal
     */
    public function escape(Environment $twig, mixed $value, ?string $charset = null): mixed
    {
        return ComponentRegistry::isComponent($value) ? $this->renderObject($twig, $value) : $this->dataEscaper->escapeHtml($value, $charset);
    }

    /**
     * {{ block }}, an object with #[AsEmailComponent] made by the application: rendered as its tag, in the layout of
     * the place it is printed in.
     */
    private function renderObject(Environment $twig, object $component): string
    {
        $name = $this->componentContextFactory->ofObject($component)->name;
        $template = $twig->createTemplate(\sprintf("{%% %s '%s' %%}{%% %s %%}", EmailComponentTokenParser::TAG, addcslashes($name, "'\\"), EmailComponentTokenParser::END_TAG));
        $this->object = $component;
        try {
            return $template->render([self::SYNTAX_VARIABLE => $this->dataEscaper->syntax(), ...$this->currentLayout()]);
        } finally {
            $this->object = null;
        }
    }

    /**
     * The variables of the layout where the template is being rendered: the content width, the row, the color, the
     * gap of the box around, the classes of the components around. {{ content }} of a component is rendered with them.
     *
     * @return array<string, mixed>
     *
     * @internal
     */
    public function currentLayout(): array
    {
        $context = $this->layouts[\count($this->layouts) - 1] ?? null;
        if (null === $context) {
            return [];
        }
        $layout = [];
        foreach ([...array_values(self::INHERITED_VARIABLES), self::CLASSES_VARIABLE] as $variable) {
            if (\array_key_exists($variable, $context)) {
                $layout[$variable] = $context[$variable];
            }
        }

        return $layout;
    }

    /**
     * The context of a component of a template with its content and its slots: {{ content }}, {{ slots.footer }}.
     * A prop of the same name wins.
     *
     * @param array<string, mixed> $context of createComponentContext()
     *
     * @return array<string, mixed>
     *
     * @internal
     */
    public function withSlots(array $context, Template $body): array
    {
        $passed = $context[ComponentContextFactory::PASSED_PROPS_VARIABLE] ?? null;
        $this_ = $context['this'] ?? null;
        $isProp = static fn (string $name): bool => \is_array($passed) && \in_array($name, $passed, true)
            || \is_object($this_) && property_exists($this_, $name) && null === $passed;
        $outer = $context;
        if (!$isProp('content')) {
            $context['content'] = new Slot($body, ComponentPreLexer::DEFAULT_BLOCK, $outer, $this);
        }
        if (!$isProp('slots')) {
            $context['slots'] = new Slots($body, $outer, $this);
        }

        return $context;
    }

    /**
     * @internal
     */
    public function getComponentProfiler(): ComponentProfiler
    {
        return $this->componentProfiler;
    }

    /**
     * The class and the template of a component, for its profile.
     *
     * @internal
     */
    public function getComponentFactory(): ComponentContextFactory
    {
        return $this->componentContextFactory;
    }

    /**
     * The color over the background at the amount: tint('#16a34a', '#ffffff', 0.12) → '#e3f2e8'.
     */
    public static function tint(string $color, string $background, float $amount): string
    {
        $rgb = static function (string $hex): ?array {
            $hex = ltrim($hex, '#');
            if (3 === \strlen($hex)) {
                $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            }

            return 1 === preg_match('/^[0-9a-f]{6}$/i', $hex) ? array_map('hexdec', str_split($hex, 2)) : null;
        };
        $front = $rgb($color);
        $back = $rgb($background);
        if (null === $front || null === $back) {
            return $color;
        }
        $amount = max(0.0, min(1.0, $amount));

        return '#'.implode('', array_map(
            static fn (int $f, int $b): string => str_pad(dechex((int) round($b + ($f - $b) * $amount)), 2, '0', \STR_PAD_LEFT),
            $front,
            $back,
        ));
    }

    /**
     * Called by the compiled EmailComponentNode before the component.
     *
     * @internal
     */
    public function enterComponent(string $name): void
    {
        $this->componentProfiler->enter($name);
    }

    /**
     * Called by the compiled EmailComponentNode after the component, even when it fails.
     *
     * @internal
     */
    public function leaveComponent(): void
    {
        $this->componentProfiler->leave();
    }

    /**
     * The <Html> of the e-mail rendered since the last call; null: none.
     *
     * @internal called by EmailRenderer
     */
    public function flushHtml(): ?Html
    {
        $html = $this->html;
        $this->html = null;

        return $html;
    }

    public function getDataEscaper(): DataEscaper
    {
        return $this->dataEscaper;
    }

    public function getWarnings(): WarningCollector
    {
        return $this->warnings;
    }

    /**
     * The theme of the e-mail being rendered.
     */
    public function getTheme(): Theme
    {
        return $this->themes->current();
    }

    public function getThemes(): Themes
    {
        return $this->themes;
    }

    public function getGlobals(): array
    {
        return [self::THEME_VARIABLE => new CurrentTheme($this->themes)];
    }

    public function getNodeVisitors(): array
    {
        return [new ComponentLoopNodeVisitor(), new HtmlSafeNodeVisitor()];
    }

    public function getTokenParsers(): array
    {
        return [new EmailComponentTokenParser(), new PropsTokenParser()];
    }

    public function getFilters(): array
    {
        return [new TwigFilter(HtmlSafeNodeVisitor::FILTER, $this->dataEscaper->neutralizeHtml(...), self::SAFE)];
    }

    public function getFunctions(): array
    {
        return [
            // Constructions of the template, trusted: in a prop too (<Anchor :href="email_unsubscribe_url()">) they stay
            new TwigFunction(
                'email_substitution',
                fn (array $context, string $name, string $default = ''): string => $this->dataEscaper->trust(SubstitutionWriter::write(self::syntax($context), $name, $default)),
                ['needs_context' => true, ...self::SAFE],
            ),
            new TwigFunction(
                'email_unsubscribe_url',
                fn (array $context): string => $this->dataEscaper->trust(SubstitutionWriter::unsubscribeUrl(self::syntax($context))),
                ['needs_context' => true, ...self::SAFE],
            ),
            // Written by ComponentPreLexer for the static attributes of <…>: a string of the template
            new TwigFunction('email_trust', $this->dataEscaper->trust(...)),
            new TwigFunction('email_concat', $this->dataEscaper->concat(...)),

            // For the templates of the components
            new TwigFunction(
                'email_warn',
                function (string $message, string $hint = ''): string {
                    $this->warnings->add($message, $hint);

                    return '';
                },
            ),
            // A light shade of a color of the theme, as a hex: Outlook knows no rgba(); email_tint('success', 0.12)
            new TwigFunction('email_tint', fn (string $color, float $amount = 0.12): string => self::tint(
                $this->themes->current()->color($color),
                $this->themes->current()->color('surface'),
                $amount,
            )),
            new TwigFunction('email_code_palette', CodeHighlighter::palette(...)),
            new TwigFunction(
                'email_markdown',
                // The captured content of <Markdown> is the template (Markup), :text="..." is the data
                fn (array $context, mixed $text): Markup => new Markup(
                    $this->markdownRenderer->render(
                        $text instanceof Markup ? (string) $text : $this->dataEscaper->neutralize((string) $text),
                        isset($context[self::SYNTAX_VARIABLE]) ? self::syntax($context) : TemplateSyntax::NONE,
                        $text instanceof Markup,
                    ),
                    'UTF-8',
                ),
                ['needs_context' => true, ...self::SAFE],
            ),
        ];
    }

    /**
     * Called by the compiled EmailComponentNode.
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $outerContext
     *
     * @return array<string, mixed>
     *
     * @internal
     */
    public function createComponentContext(string $name, array $props, array $outerContext): array
    {
        [$object, $this->object] = [$this->object, null];
        if (null !== $object) {
            $props = get_object_vars($object);
        }
        // A component with a class: its props are known here; an anonymous one: by its {% props %} (checkProps())
        $classProps = $this->componentContextFactory->classProps($name);
        $class = $this->componentContextFactory->getMetadata($name)->class;

        // The defaults of the theme and of the boxes around, the variants, mobile: and dark:, under the given props
        $ancestors = array_values(array_map('strval', (array) ($outerContext[self::CLASSES_VARIABLE] ?? [])));
        $resolved = $this->propsPipeline->resolve(
            $name,
            $class,
            $props,
            (array) ($outerContext[self::INHERITED_VARIABLES[RenderContext::DEFAULTS]] ?? []),
            $ancestors,
            isset($outerContext[self::INHERITED_VARIABLES[RenderContext::COLOR]]),
            $classProps,
            \is_object($outerContext['this'] ?? null) ? $outerContext['this'] : null,
        );
        $props = $resolved['props'];

        $context = $this->componentContextFactory->create($name, $props, $outerContext, $object);
        // The props of the look of a built-in component: attributes of the HTML, as if it had no such props
        if ([] !== $resolved['attributes'] && ($context['attributes'] ?? null) instanceof ComponentAttributes) {
            $context['attributes'] = new ComponentAttributes([...$context['attributes']->all(), ...$resolved['attributes']]);
        }
        $context[EmailComponentNode::PARENT_VARIABLE] = $this->componentContextFactory->getTemplate($name);
        $context[self::COMPONENT_VARIABLE] = $name;
        // The defaults for the components inside, with the ones this component gives
        $context[self::INHERITED_VARIABLES[RenderContext::DEFAULTS]] = $resolved['scoped'];
        $context[self::CLASSES_VARIABLE] = [...$ancestors, \is_scalar($props['class'] ?? null) ? (string) $props['class'] : ''];

        if (null !== $classProps && ($context['attributes'] ?? null) instanceof ComponentAttributes) {
            $this->propsPipeline->check($name, $class, array_map('strval', array_keys($context['attributes']->all())), $props, $classProps);
        }

        // The props printed by {{ attributes }} are escaped there, not by Twig: the data among them is neutralized here
        if (($context['attributes'] ?? null) instanceof ComponentAttributes) {
            $context['attributes'] = $context['attributes']->map(
                fn (mixed $value): mixed => \is_string($value) ? $this->dataEscaper->neutralize($value) : $value,
            );
        }

        return $context;
    }

    /**
     * Called by the compiled {% props %} of a component: a string for a true/false prop is made bool,
     * the given props it does not declare are checked, with warnings.
     *
     * @param array<string, mixed> $context
     * @param list<string>         $names    the declared props
     * @param list<string>         $booleans the ones with a true/false default
     *
     * @return array<string, mixed>
     *
     * @internal
     */
    public function checkProps(array $context, array $names, array $booleans): array
    {
        $component = $context[self::COMPONENT_VARIABLE] ?? null;
        if (!\is_string($component)) {
            return $context;
        }

        $passed = (array) ($context[ComponentContextFactory::PASSED_PROPS_VARIABLE] ?? []);
        // no<prop> without a value: the true/false prop is false, <Card noborder>
        foreach ($booleans as $name) {
            foreach (['no'.$name, 'no-'.$name] as $negation) {
                if (\in_array($negation, $passed, true) && true === ($context[$negation] ?? null) && !\in_array($name, $passed, true)) {
                    $context[$name] = false;
                    unset($context[$negation]);
                    $passed = array_values(array_diff($passed, [$negation]));
                    if (($context['attributes'] ?? null) instanceof ComponentAttributes) {
                        $context['attributes'] = $context['attributes']->without($negation);
                    }
                }
            }
        }
        $given = array_intersect_key($context, array_flip(array_intersect($booleans, $passed)));
        foreach ($this->propsChecker->booleans($component, $given, $booleans) as $name => $value) {
            $context[$name] = $value;
        }

        $template = (string) ($context[EmailComponentNode::PARENT_VARIABLE] ?? '');
        $builtin = str_starts_with($template, '@'.BuiltinTemplates::TWIG_NAMESPACE.'/');
        $this->propsChecker->attributes($component, array_values(array_diff($passed, $names)), $names, $builtin);

        return $context;
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function syntaxOrNull(array $context): ?TemplateSyntax
    {
        return isset($context[self::SYNTAX_VARIABLE]) ? self::syntax($context) : null;
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function syntax(array $context): TemplateSyntax
    {
        $syntax = $context[self::SYNTAX_VARIABLE] ?? null;
        if ($syntax instanceof TemplateSyntax) {
            return $syntax;
        }
        if (\is_string($syntax) && null !== ($value = TemplateSyntax::tryFrom($syntax))) {
            return $value;
        }

        throw new \LogicException(\sprintf('The template engine of the e-mail is unknown: render it with EmailRenderer::render() or set "%s"', self::SYNTAX_VARIABLE));
    }
}

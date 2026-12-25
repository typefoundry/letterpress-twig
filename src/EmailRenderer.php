<?php

namespace Typefoundry\Letterpress\Twig;

use Psr\Log\LoggerInterface;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\TemplateWrapper;
use Typefoundry\Letterpress\Cache\RenderCacheInterface;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Components\Main\Html;
use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Css\CssFrameworkInterface;
use Typefoundry\Letterpress\Css\CssProviderInterface;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Css\Stylesheets;
use Typefoundry\Letterpress\Css\StylesheetsCssProvider;
use Typefoundry\Letterpress\Email\EmailMetadata;
use Typefoundry\Letterpress\Email\TemplateEmail;
use Typefoundry\Letterpress\Infrastructure\Css\CssInliner;
use Typefoundry\Letterpress\Inspection\Lint\EmailLinter;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\Inspection\Profile\ComponentProfile;
use Typefoundry\Letterpress\Inspection\Profile\RenderProfile;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\Rendering\EmailProcessor;
use Typefoundry\Letterpress\Syntax\SyntaxGuard;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Text\HtmlToTextConverter;
use Typefoundry\Letterpress\Utm\UtmTagger;

/**
 * Builds the HTML (and the text version) of an e-mail from a Twig template with <…> components:
 * Twig, its data escaped for the template engine of the e-mail → the constructions of the template engine guarded
 * → CSS inlined → the text made → the constructions put back → minified → checked (EmailLinter).
 *
 * Pure PHP: EmailRendererBuilder; Symfony: LetterpressBundle.
 */
final class EmailRenderer
{
    /** The stylesheets the e-mail being built adds for itself */
    private readonly Stylesheets $stylesheets;

    private readonly EmailProcessor $processor;

    /** @var array<string, array{string, TemplateSyntax}> the theme and the template engine of <Html> by template: the next e-mail of it starts in them */
    private array $declared = [];

    /** The <Html> of the last template rendered; null: none */
    private ?Html $renderedHtml = null;

    /**
     * @param iterable<CssProviderInterface> $cssProviders
     * @param LoggerInterface|null           $logger       gets the warnings of every e-mail (EmailWarning)
     */
    public function __construct(
        private readonly Environment $twig,
        iterable $cssProviders = [],
        SyntaxGuard $syntaxGuard = new SyntaxGuard(),
        CssInliner $cssInliner = new CssInliner(),
        HtmlToTextConverter $textConverter = new HtmlToTextConverter(),
        ?HtmlMinifier $minifier = new HtmlMinifier(),
        EmailLinter $linter = new EmailLinter(),
        private readonly ?LoggerInterface $logger = null,
        private readonly ?UtmTagger $utm = null,
        /** The built e-mails by the output of Twig: what is after Twig is not made again */
        private readonly ?RenderCacheInterface $cache = null,
    ) {
        $cssProviders = [...$cssProviders];
        // The stylesheets of one e-mail (<Style href="emails/css/welcome.css" /> in its <Head>), found as the templates are, after
        // the ones of the files of all
        $this->stylesheets = new Stylesheets(fn (string $href): string => $this->twig->getLoader()->getSourceContext($href)->getCode());
        // After the theme and the files (the ones of the built-in components come first), before the CSS frameworks
        // (Tailwind), whose classes win over them as their props do
        $position = \count($cssProviders);
        foreach ($cssProviders as $index => $cssProvider) {
            if ($cssProvider instanceof CssFrameworkInterface) {
                $position = $index;
                break;
            }
        }
        $themes = $twig->hasExtension(EmailComponentExtension::class) ? $twig->getExtension(EmailComponentExtension::class)->getThemes() : null;
        array_splice($cssProviders, $position, 0, [new StylesheetsCssProvider($this->stylesheets, $themes)]);
        // What is made after Twig is the same for every template engine: letterpress
        $this->processor = new EmailProcessor($cssProviders, $syntaxGuard, $cssInliner, $textConverter, $minifier, $linter);
        // The stylesheets of the application: their classes that are box props work as the props
        if ($twig->hasExtension(EmailComponentExtension::class)) {
            $extension = $twig->getExtension(EmailComponentExtension::class);
            $extension->setCssClassProps(CssClassProps::ofProviders($cssProviders));
            $extension->setStylesheets($this->stylesheets);
            $extension->setCssFrameworks($cssProviders);
        }
    }

    /**
     * The HTML of an e-mail. Two ways, like Symfony UX Twig components:
     *
     *     $renderer->render(new OrderEmail($order));                                               // a class with #[AsEmail]
     *     $renderer->render('emails/order.html.twig', ['order' => $order]);                         // a template and an array
     *
     * The theme, the template engine and the UTM parameters of the e-mail are on the <Html> of its template.
     *
     * @param object|string        $email   an object with #[AsEmail] or the name of a template
     * @param array<string, mixed> $context variables of the template; for an object, added to its public properties
     * @param TemplateSyntax|null  $syntax  the template engine: overrides the one of <Html syntax="...">
     * @param string|null          $theme   the name of the theme: overrides the one of <Html theme="...">
     */
    public function render(object|string $email, array $context = [], ?TemplateSyntax $syntax = null, ?string $theme = null): string
    {
        return $this->build($email, $context, $syntax, false, $theme)->html;
    }

    /**
     * The text version of an e-mail ("body.plaintext" of the mail service), with the substitutions kept. Arguments of render().
     *
     * @param array<string, mixed> $context
     * @param string|null          $theme   the name of the theme: overrides the one of <Html theme="...">
     */
    public function renderText(object|string $email, array $context = [], ?TemplateSyntax $syntax = null, ?string $theme = null): string
    {
        return $this->build($email, $context, $syntax, true, $theme)->text;
    }

    /**
     * The HTML, the text version and the warnings at once: the template is rendered once. Arguments of render().
     *
     * @param array<string, mixed> $context
     * @param string|null          $theme   the name of the theme: overrides the one of <Html theme="...">
     */
    public function renderHtmlAndText(object|string $email, array $context = [], ?TemplateSyntax $syntax = null, ?string $theme = null): RenderedEmail
    {
        return $this->build($email, $context, $syntax, true, $theme);
    }

    /**
     * What mail clients would show wrong in the e-mail: the size for Gmail, CSS, images, links... Arguments of render().
     *
     * @param array<string, mixed> $context
     *
     * @return list<EmailWarning>
     */
    public function validate(object|string $email, array $context = [], ?TemplateSyntax $syntax = null, ?string $theme = null): array
    {
        return $this->build($email, $context, $syntax, false, $theme)->warnings;
    }

    /**
     * Inlines the CSS into a rendered HTML, keeping the constructions of the template engine.
     * The HTML is not escaped by this engine: its data is not neutralized (DataEscaper).
     */
    public function inline(string $html, TemplateSyntax $syntax): string
    {
        return $this->processor->process($html, $syntax, false)->html;
    }

    public function getTwig(): Environment
    {
        return $this->twig;
    }

    /**
     * An email from the source of a template, not from a file: a snippet of the documentation, a test.
     *
     * @param array<string, mixed> $context
     */
    public function renderString(string $source, array $context = [], ?TemplateSyntax $syntax = null, ?string $theme = null, string $name = 'string'): RenderedEmail
    {
        return $this->buildAsDeclared($this->twig->createTemplate($source, $name), $context, $syntax, true, $theme);
    }

    /**
     * @param array<string, mixed> $context
     * @param TemplateSyntax|null  $syntax  null: the one of <Html syntax="...">, or none
     * @param string|null          $theme   the name of the theme; null: the one of <Html theme="...">, or the default one
     */
    private function build(object|string $email, array $context, ?TemplateSyntax $syntax, bool $withText, ?string $theme = null): RenderedEmail
    {
        if (\is_object($email)) {
            $metadata = EmailMetadata::of($email);
            $template = $metadata->template;
            $context = [...EmailMetadata::variables($email), ...$context];
            // {email} of utm_campaign: the name of the class, or of the template of an e-mail without one (black-friday)
            $utmEmail = $email instanceof TemplateEmail ? (string) preg_replace('/(\.html)?\.twig$/', '', basename($email->template)) : $email::class;
        } else {
            $template = $email;
        }

        return $this->buildAsDeclared($template, $context, $syntax, $withText, $theme, $utmEmail ?? '');
    }

    /**
     * The e-mail is built in the theme and the template engine given, else the ones of its <Html theme="..."
     * syntax="...">: the components, the stylesheets and Tailwind use the theme while it is built, the data are escaped
     * for the template engine. They are known once the template is rendered: an e-mail rendered in others is built
     * again in its own; the next ones of the template start in them.
     *
     * @param array<string, mixed> $context
     * @param string               $utmEmail the e-mail for {email} of the UTM parameters
     */
    private function buildAsDeclared(string|TemplateWrapper $template, array $context, ?TemplateSyntax $syntax, bool $withText, ?string $theme, string $utmEmail = ''): RenderedEmail
    {
        $themes = $this->twig->getExtension(EmailComponentExtension::class)->getThemes();
        $name = $template instanceof TemplateWrapper ? $template->getTemplateName() : $template;
        $build = function (string $theme, TemplateSyntax $syntax) use ($themes, $template, $context, $withText, $utmEmail): RenderedEmail {
            $context[EmailComponentExtension::SYNTAX_VARIABLE] = $syntax;

            return $themes->with($theme, fn (): RenderedEmail => $this->buildInTheme($template, $context, $syntax, $withText, $theme, $utmEmail));
        };

        $start = [$theme ?? $this->declared[$name][0] ?? $themes->getDefaultName(), $syntax ?? $this->declared[$name][1] ?? TemplateSyntax::NONE];
        $rendered = $build(...$start);
        $html = $this->renderedHtml;
        $this->declared[$name] = [
            null !== $html && '' !== $html->theme ? $html->theme : $themes->getDefaultName(),
            null !== $html && '' !== $html->syntax ? self::syntaxOf($html->syntax) : TemplateSyntax::NONE,
        ];
        $own = [$theme ?? $this->declared[$name][0], $syntax ?? $this->declared[$name][1]];

        return $own === $start ? $rendered : $build(...$own);
    }

    private static function syntaxOf(string $syntax): TemplateSyntax
    {
        return TemplateSyntax::tryFrom($syntax) ?? throw new \InvalidArgumentException(\sprintf('<Html syntax="%s">: no such template engine; the ones: %s.', $syntax, implode(', ', array_map(static fn (TemplateSyntax $case): string => $case->value, TemplateSyntax::cases()))));
    }

    /**
     * @param array<string, mixed> $context
     * @param string               $utmEmail the e-mail for {email} of the UTM parameters: its class or its template
     */
    private function buildInTheme(string|TemplateWrapper $template, array $context, TemplateSyntax $syntax, bool $withText, string $theme, string $utmEmail = ''): RenderedEmail
    {
        $templateName = $template instanceof TemplateWrapper ? $template->getTemplateName() : $template;
        $extension = $this->twig->getExtension(EmailComponentExtension::class);
        $dataEscaper = $extension->getDataEscaper();
        $extension->getWarnings()->flush();
        $extension->getComponentProfiler()->flush();
        $this->stylesheets->reset();
        // The stylesheet of the theme (.sheet of its CSS): of all its e-mails, first
        $themeStylesheet = $extension->getThemes()->current()->stylesheet;
        if ('' !== $themeStylesheet) {
            $this->stylesheets->addCss('@theme', $themeStylesheet);
        }
        $extension->flushHtml();
        $dataEscaper->begin($syntax);
        $start = hrtime(true);
        try {
            $html = $this->twig->render($template, $context);
        } catch (RuntimeError $exception) {
            throw self::explainUndefinedVariable($exception, $syntax);
        } finally {
            $this->renderedHtml = $extension->flushHtml();
            $dataEscaper->end();
            $componentWarnings = $extension->getWarnings()->flush();
            $componentTimes = $extension->getComponentProfiler()->flush();
        }
        $steps = [RenderProfile::STEP_TWIG => (hrtime(true) - $start) / 1e6];
        // Before the text version is made from it: the links of both get the UTM parameters
        if (null !== $this->utm) {
            $html = $this->utm->tag($html, $this->renderedHtml->utm ?? [], $utmEmail);
        }

        if (null !== $this->cache && $this->cache->cachesHtml($syntax)) {
            // The output of Twig is the key: other data or another template is another e-mail. The warnings of
            // the components are of this render, the others are of the HTML and come with it.
            $start = hrtime(true);
            $built = $this->cache->get(
                RenderCacheInterface::KIND_HTML,
                // The stylesheets the e-mail added: their CSS is not in the output of Twig
                [$html, $syntax->value, $withText, $theme, $this->processor->minifies(), $this->stylesheets->version()],
                function () use ($html, $syntax, $withText, &$steps): array {
                    $built = $this->processor->process($html, $syntax, $withText, [], $steps);

                    return [$built->html, $built->text, $built->warnings];
                },
                $hit,
            );
            if ($hit) {
                $steps[RenderProfile::STEP_CACHE] = (hrtime(true) - $start) / 1e6;
            }
            $rendered = new RenderedEmail($built[0], $built[1], $syntax, [...$componentWarnings, ...$built[2]]);
        } else {
            $rendered = $this->processor->process($html, $syntax, $withText, $componentWarnings, $steps);
        }
        $rendered = new RenderedEmail(
            $rendered->html,
            $rendered->text,
            $rendered->syntax,
            $rendered->warnings,
            new RenderProfile($templateName, $steps, $this->componentProfiles($componentTimes), $theme),
        );
        foreach ($rendered->warnings as $warning) {
            $this->logger?->log(
                match ($warning->level) {
                    EmailWarning::ERROR => 'error',
                    EmailWarning::WARNING => 'warning',
                    default => 'debug',
                },
                \sprintf('E-mail "%s": %s', $templateName, $warning),
                ['warning' => $warning],
            );
        }

        return $rendered;
    }

    /**
     * {{ Name }} is a variable of Twig, filled when the e-mail is built, not a substitution of the mail service filled when
     * it is sent: the error says how to write the substitution.
     */
    private static function explainUndefinedVariable(RuntimeError $exception, TemplateSyntax $syntax): RuntimeError
    {
        if (1 !== preg_match('/^Variable "([^"]+)" does not exist/', $exception->getRawMessage(), $match)) {
            return $exception;
        }

        $exception->appendMessage(TemplateSyntax::NONE === $syntax
            ? \sprintf(' Pass "%s" to render(), or give it a default: {{ %s ?? \'\' }}.', $match[1], $match[1])
            : \sprintf(
                ' {{ }} is a variable of Twig, filled when the e-mail is built: pass "%1$s" to render(). If it is a substitution of the mail service, filled when the e-mail is sent, write [[ %1$s ]] or <Substitution name="%1$s" />.',
                $match[1],
            ));

        return $exception;
    }

    /**
     * @param array<string, array{count: int, duration: float}> $times of ComponentProfiler::flush()
     *
     * @return list<ComponentProfile>
     */
    private function componentProfiles(array $times): array
    {
        $factory = $this->twig->getExtension(EmailComponentExtension::class)->getComponentFactory();
        $profiles = [];
        foreach ($times as $name => $time) {
            $metadata = $factory->getMetadata($name);
            $profiles[] = new ComponentProfile(
                $name,
                $metadata->template,
                $metadata->class,
                BuiltinComponents::isBuiltinClass($metadata->class),
                $time['count'],
                $time['duration'],
            );
        }

        return $profiles;
    }
}

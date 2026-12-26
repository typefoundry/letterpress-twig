<?php

namespace Typefoundry\Letterpress\Twig;

use Composer\InstalledVersions;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Twig\Extension\ExtensionInterface;
use Twig\Loader\FilesystemLoader;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentFactoryInterface;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Component\ConstructorComponentFactory;
use Typefoundry\Letterpress\Css\CssProviderInterface;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Css\ResponsiveCssProvider;
use Typefoundry\Letterpress\Css\ThemeCssProvider;
use Typefoundry\Letterpress\Infrastructure\Cache\RenderCache;
use Typefoundry\Letterpress\Infrastructure\Css\FileCssProvider;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\ThemeChecker;
use Typefoundry\Letterpress\Theme\Themes;
use Typefoundry\Letterpress\Utm\UtmTagger;

/**
 * EmailRenderer without a framework:
 *
 *     $renderer = EmailRendererBuilder::create()
 *         ->addTemplatePath(__DIR__ . '/templates')
 *         ->setTheme(new Theme(colors: ['primary' => '#16a34a']))
 *         ->addCssFile(__DIR__ . '/templates/css')
 *         ->addComponent(Price::class)
 *         ->setCacheDirectory(__DIR__ . '/var/cache/email')
 *         ->build();
 *
 *     $html = $renderer->render(new OrderEmail($order));
 */
final class EmailRendererBuilder
{
    /** @var array<string, string> */
    private array $utmParameters = [];

    /** @var array{CacheItemPoolInterface, string, bool, ?int, string}|null the pool, html, css, lifetime, version */
    private ?array $cache = null;

    /** @var list<string> */
    private array $utmDomains = [];

    /** @var list<array{string, string}> */
    private array $templatePaths = [];
    /** @var list<string> */
    private array $cssFiles = [];
    /** @var list<CssProviderInterface> */
    private array $cssProviders = [];
    /** @var list<class-string> */
    private array $componentClasses = [];
    /** @var list<ExtensionInterface> */
    private array $twigExtensions = [];
    /** @var list<string> */
    private array $tagPrefixes = [ComponentPreLexer::DEFAULT_PREFIX];

    private bool $bareTags = true;
    private string $anonymousTemplateDirectory = 'components';
    private SubstitutionAliases $aliases;
    private ComponentFactoryInterface $componentFactory;
    private Theme $theme;

    /** @var array<string, Theme> the other themes: name → theme */
    private array $themes = [];
    private ?string $cacheDirectory = null;
    private bool $debug = false;
    private bool $builtinComponents = true;
    private bool|HtmlMinifier $minify = true;
    private ?LoggerInterface $logger = null;
    /** @var array{css: string, stateCacheFile: ?string}|null */
    private ?array $tailwind = null;

    private function __construct()
    {
        $this->aliases = new SubstitutionAliases();
        $this->componentFactory = new ConstructorComponentFactory();
        $this->theme = new Theme();
    }

    public static function create(): self
    {
        return new self();
    }

    public function addTemplatePath(string $path, string $namespace = FilesystemLoader::MAIN_NAMESPACE): self
    {
        $this->templatePaths[] = [$path, $namespace];

        return $this;
    }

    /**
     * Colors, fonts, sizes: the built-in components, their props and Tailwind use them.
     */
    public function setTheme(Theme $theme): self
    {
        $this->theme = $theme;

        return $this;
    }

    /**
     * One more theme, for the e-mails with <Html theme="name"> or render(theme: 'name').
     * The one of setTheme() is the default one, "default".
     */
    public function addTheme(string $name, Theme $theme): self
    {
        $this->themes[$name] = $theme;

        return $this;
    }

    /**
     * A stylesheet inlined into every e-mail, or a directory: every *.css in it and its subdirectories, in the order
     * of their paths.
     */
    public function addCssFile(string $file): self
    {
        $this->cssFiles[] = $file;

        return $this;
    }

    public function addCssProvider(CssProviderInterface $cssProvider): self
    {
        $this->cssProviders[] = $cssProvider;

        return $this;
    }

    /**
     * Tailwind utility classes, with the theme as its @theme: bg-primary, font-sans, the mobile: variant.
     *
     * @param string $css more of its configuration: '@theme { --color-brand: #3b82f6; }', @utility...
     */
    public function enableTailwind(string $css = '', ?string $stateCacheFile = null): self
    {
        $this->tailwind = ['css' => $css, 'stateCacheFile' => $stateCacheFile];

        return $this;
    }

    /**
     * @param class-string $class with #[AsEmailComponent]
     */
    public function addComponent(string $class): self
    {
        $this->componentClasses[] = $class;

        return $this;
    }

    public function setComponentFactory(ComponentFactoryInterface $componentFactory): self
    {
        $this->componentFactory = $componentFactory;

        return $this;
    }

    /**
     * <Html>, <Button>... (BuiltinComponents), on by default.
     */
    public function useBuiltinComponents(bool $use): self
    {
        $this->builtinComponents = $use;

        return $this;
    }

    public function setAnonymousTemplateDirectory(string $directory): self
    {
        $this->anonymousTemplateDirectory = $directory;

        return $this;
    }

    /**
     * Prefixes of the component tags: "twig" (<Button>) always, more of them besides: "mail" for <mail:Button>.
     */
    public function setTagPrefixes(string ...$prefixes): self
    {
        $this->tagPrefixes = [ComponentPreLexer::DEFAULT_PREFIX, ...$prefixes];

        return $this;
    }

    /**
     * Component tags without a prefix, as in JSX: <Button>, <Ui:Alert>. On by default.
     */
    public function setBareTags(bool $bareTags): self
    {
        $this->bareTags = $bareTags;

        return $this;
    }

    public function setSubstitutionAliases(SubstitutionAliases $aliases): self
    {
        $this->aliases = $aliases;

        return $this;
    }

    public function addTwigExtension(ExtensionInterface $extension): self
    {
        $this->twigExtensions[] = $extension;

        return $this;
    }

    /**
     * The built HTML without the whitespace and comments (but the ones of Outlook), on by default:
     * Gmail clips an e-mail over 102 KB. new HtmlMinifier(compactAttributes: false) keeps the classes of the components.
     */
    public function setMinify(bool|HtmlMinifier $minify): self
    {
        $this->minify = $minify;

        return $this;
    }

    /**
     * Gets the warnings of every e-mail built: the size, CSS mail clients do not support...
     */
    public function setLogger(?LoggerInterface $logger): self
    {
        $this->logger = $logger;

        return $this;
    }

    public function setCacheDirectory(?string $directory): self
    {
        $this->cacheDirectory = $directory;

        return $this;
    }

    public function setDebug(bool $debug): self
    {
        $this->debug = $debug;

        return $this;
    }

    /**
     * UTM parameters of the links: ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => '{email}'].
     *
     * @param array<string, string> $parameters
     * @param list<string>          $domains    the links tagged; empty: all
     */
    public function setUtm(array $parameters, array $domains = []): self
    {
        $this->utmParameters = $parameters;
        $this->utmDomains = $domains;

        return $this;
    }

    /**
     * What is built after Twig, kept in a PSR-6 pool (RenderCache): the built e-mails by the output of Twig and the
     * CSS of Tailwind by the classes. The themes, the stylesheets and Tailwind are in the keys; $version is for
     * the rest, your CSS providers: change it when their CSS changes.
     *
     * @param string $html RenderCache::HTML_*: substitutions (the e-mails of a template engine), all, none
     */
    public function setCache(CacheItemPoolInterface $pool, string $html = RenderCache::HTML_SUBSTITUTIONS, bool $css = true, ?int $lifetime = 86400, string $version = ''): self
    {
        $this->cache = [$pool, $html, $css, $lifetime, $version];

        return $this;
    }

    public function build(): EmailRenderer
    {
        $loader = new FilesystemLoader();
        foreach ($this->templatePaths as [$path, $namespace]) {
            $loader->addPath($path, $namespace);
        }

        $registry = new ComponentRegistry(
            [],
            $this->anonymousTemplateDirectory,
            $this->builtinComponents ? BuiltinTemplates::templates() : [],
            new TwigTemplateExists($loader),
            $this->builtinComponents ? BuiltinComponents::classes() : [],
        );
        foreach ($this->componentClasses as $class) {
            $registry->addClass($class);
        }

        $themes = new Themes([Themes::DEFAULT => $this->theme, ...$this->themes], Themes::DEFAULT);
        $this->checkThemes([Themes::DEFAULT => $this->theme, ...$this->themes], $registry);

        $twig = EmailEnvironmentFactory::create(
            $loader,
            new ComponentContextFactory($registry, $this->componentFactory),
            $this->aliases,
            ['cache' => $this->cacheDirectory ?? false, 'debug' => $this->debug, 'auto_reload' => $this->debug],
            $this->twigExtensions,
            $themes,
            $this->tagPrefixes,
            $this->bareTags,
        );

        // The fixed defaults of the components, the theme, the stylesheets, Tailwind and the other providers
        $cssProviders = [];
        if ($this->builtinComponents) {
            $cssProviders[] = new FileCssProvider([BuiltinComponents::stylesheet()]);
            $cssProviders[] = new ThemeCssProvider($themes);
            $cssProviders[] = new ResponsiveCssProvider($themes);
        }
        if ([] !== $this->cssFiles) {
            $cssProviders[] = new FileCssProvider($this->cssFiles, $themes);
        }
        $cache = null;
        if (null !== $this->cache) {
            [$pool, $html, $css, $lifetime, $version] = $this->cache;
            $files = array_map(static fn (string $file): string => $file.':'.(is_file($file) ? (string) hash_file('xxh128', $file) : ''), FileCssProvider::files($this->cssFiles));
            $cache = new RenderCache($pool, hash('xxh128', serialize([$version, $themes, $files, $this->tailwind, $this->minify, $this->utmParameters, $this->utmDomains, self::packageVersion()])), $html, $css, $lifetime);
        }
        if (null !== $this->tailwind) {
            $cssProviders[] = new TailwindCssProvider(
                $this->tailwind['css'],
                $this->tailwind['stateCacheFile'],
                theme: $themes,
                cache: $cache,
            );
        }

        return new EmailRenderer(
            $twig,
            [...$cssProviders, ...$this->cssProviders],
            minifier: true === $this->minify ? new HtmlMinifier() : ($this->minify ?: null),
            logger: $this->logger,
            utm: new UtmTagger($this->utmParameters, $this->utmDomains),
            cache: $cache,
        );
    }

    /**
     * The mistakes of the themes are said when the renderer is built: colors that are not hex, a component or a
     * prop of the defaults and the variants that does not exist.
     *
     * @param array<string, Theme> $themes
     */
    private function checkThemes(array $themes, ComponentRegistry $registry): void
    {
        $known = [];
        foreach ($registry->all() as $name => $component) {
            $known[(string) $name] = $component->class;
        }
        if ($this->builtinComponents) {
            $known += BuiltinComponents::classes();
        }
        foreach ($this->templatePaths as [$path]) {
            $directory = rtrim($path, '/').'/'.$this->anonymousTemplateDirectory;
            if (!is_dir($directory)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof \SplFileInfo && str_ends_with($file->getFilename(), '.html.twig')) {
                    $known[str_replace('/', ':', substr($file->getPathname(), \strlen($directory) + 1, -\strlen('.html.twig')))] ??= null;
                }
            }
        }

        $errors = [];
        foreach ($themes as $name => $theme) {
            foreach ([
                ...ThemeChecker::optionErrors($theme->colors, $theme->darkColors),
                ...ThemeChecker::componentErrors($theme->components, $theme->variants, $known, $theme->colors),
            ] as $error) {
                $errors[] = \sprintf('theme "%s", %s', $name, $error);
            }
        }
        if ([] !== $errors) {
            throw new \InvalidArgumentException("The e-mail themes:\n- ".implode("\n- ", $errors));
        }
    }

    private static function packageVersion(): ?string
    {
        $package = 'typefoundry/letterpress-bundle';

        return InstalledVersions::isInstalled($package) ? InstalledVersions::getReference($package) ?? InstalledVersions::getVersion($package) : null;
    }
}

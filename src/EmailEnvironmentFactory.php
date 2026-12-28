<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Environment;
use Twig\Extension\ExtensionInterface;
use Twig\Loader\LoaderInterface;
use Twig\Runtime\EscaperRuntime;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * The Twig environment of e-mails: a separate one, its lexer knows <…> and the substitution aliases,
 * its output is escaped with the "email_html" strategy (DataEscaper). The Twig of an application is left as it is.
 */
final class EmailEnvironmentFactory
{
    /**
     * @param array<string, mixed>         $options     options of Twig\Environment: cache, debug, strict_variables...
     * @param iterable<ExtensionInterface> $extensions
     * @param list<string>                 $tagPrefixes <Button>, more: ["twig", "mail"]
     * @param bool                         $bareTags    <Button> without a prefix, as in JSX
     */
    public static function create(
        LoaderInterface $loader,
        ComponentContextFactory $componentContextFactory,
        SubstitutionAliases $aliases = new SubstitutionAliases(),
        array $options = [],
        iterable $extensions = [],
        Theme|Themes $theme = new Theme(),
        array $tagPrefixes = [ComponentPreLexer::DEFAULT_PREFIX],
        bool $bareTags = true,
    ): Environment {
        $twig = new Environment($loader, $options + ['autoescape' => DataEscaper::STRATEGY, 'strict_variables' => true]);
        $twig->setLexer(new EmailComponentLexer($twig, new ComponentPreLexer($aliases, $tagPrefixes, $bareTags)));

        $extension = new EmailComponentExtension($componentContextFactory, $theme);
        $twig->addExtension($extension);
        foreach ($extensions as $applicationExtension) {
            $twig->addExtension($applicationExtension);
        }

        $escaper = $twig->getRuntime(EscaperRuntime::class);
        // HTML escaping with the data neutralized for the template engine of the e-mail; {{ block }}, an object with
        // #[AsEmailComponent], is rendered as its tag
        $escaper->setEscaper(DataEscaper::STRATEGY, static fn (mixed $value, ?string $charset = null): mixed => $extension->escape($twig, $value, $charset));
        $escaper->addSafeClass(ComponentAttributes::class, ['html', DataEscaper::STRATEGY]);
        // {{ content }} of a component: the HTML of its body
        $escaper->addSafeClass(Slot::class, ['all']);

        return $twig;
    }
}

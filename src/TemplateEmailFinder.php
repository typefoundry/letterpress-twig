<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Loader\FilesystemLoader;
use Typefoundry\Letterpress\Email\EmailMetadata;
use Typefoundry\Letterpress\Email\TemplateEmail;

/**
 * The e-mails among the templates, wherever they are, by their syntax: a template that starts with <Html> (or
 * <twig:Html>), or with a component whose template does, as <Layout> of the application. The templates of the
 * components and the ones of the classes with #[AsEmail] are not counted again.
 *
 * Each one is a TemplateEmail: its id stands for a class in the preview and the export, its data are in
 * <name>.preview.json next to it.
 */
final class TemplateEmailFinder
{
    /** The first component of a template: <Layout, <twig:Layout, <Shop:Header */
    private const FIRST_COMPONENT = '/<(?:[a-z][\w-]*:)?([A-Z][A-Za-z0-9_]*(?::[A-Z][A-Za-z0-9_]*)*)(?=[\s\/>])/';

    /** The components that are not the e-mail itself: written before it */
    private const BEFORE_THE_EMAIL = ['Style'];

    /** @var list<string>|null */
    private ?array $ids = null;

    /**
     * @param list<class-string> $classes the classes with #[AsEmail]: their templates are theirs
     */
    public function __construct(
        private readonly FilesystemLoader $loader,
        private readonly string $anonymousTemplateDirectory = 'components',
        private readonly array $classes = [],
    ) {
    }

    /**
     * The ids of the e-mails that are templates alone: TemplateEmail::id("promo/black-friday.html.twig").
     *
     * @return list<string>
     */
    public function ids(): array
    {
        if (null !== $this->ids) {
            return $this->ids;
        }
        $ofClasses = [];
        foreach ($this->classes as $class) {
            try {
                $ofClasses[EmailMetadata::ofClass($class)->template] = true;
            } catch (\Throwable) {
            }
        }

        $ids = [];
        foreach ($this->loader->getPaths() as $root) {
            $root = rtrim($root, '/');
            if (!is_dir($root)) {
                continue;
            }
            $components = $root.'/'.trim($this->anonymousTemplateDirectory, '/').'/';
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), '.html.twig') || str_starts_with($file->getPathname(), $components)) {
                    continue;
                }
                $template = substr($file->getPathname(), \strlen($root) + 1);
                if (isset($ofClasses[$template]) || !$this->isEmail((string) file_get_contents($file->getPathname()), $root)) {
                    continue;
                }
                TemplateEmail::register($template, $file->getPathname());
                $ids[TemplateEmail::id($template)] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids, \SORT_STRING);

        return $this->ids = $ids;
    }

    /**
     * Whether a template is an e-mail: its first component is <Html>, or a component of a template that is one.
     *
     * @param array<string, true> $seen
     */
    public function isEmail(string $source, string $root, array $seen = []): bool
    {
        // Not the components in the Twig comments
        $source = (string) preg_replace('/\{#.*?#\}/s', '', $source);
        preg_match_all(self::FIRST_COMPONENT, $source, $matches);
        $first = null;
        foreach ($matches[1] as $name) {
            if (!\in_array($name, self::BEFORE_THE_EMAIL, true)) {
                $first = $name;
                break;
            }
        }
        if (null === $first) {
            return false;
        }
        if ('Html' === $first) {
            return true;
        }
        $component = $root.'/'.trim($this->anonymousTemplateDirectory, '/').'/'.str_replace(':', '/', $first).'.html.twig';
        if (isset($seen[$component]) || !is_file($component)) {
            return false;
        }

        return $this->isEmail((string) file_get_contents($component), $root, [...$seen, $component => true]);
    }
}

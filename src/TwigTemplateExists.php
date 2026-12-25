<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Loader\LoaderInterface;
use Typefoundry\Letterpress\Component\TemplateExistsInterface;

/**
 * The templates of the components in the Twig loader.
 */
final readonly class TwigTemplateExists implements TemplateExistsInterface
{
    public function __construct(
        private LoaderInterface $loader,
    ) {
    }

    public function exists(string $template): bool
    {
        return $this->loader->exists($template);
    }
}

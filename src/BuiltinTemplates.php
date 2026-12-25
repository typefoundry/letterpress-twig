<?php

namespace Typefoundry\Letterpress\Twig;

use Typefoundry\Letterpress\Component\BuiltinComponents;

/**
 * The templates of the built-in components (Button, Row...): they have none, they write their HTML in PHP
 * (RendersHtml), the same for every template engine.
 */
final class BuiltinTemplates
{
    /** The namespace of the built-in components, for the ones of the application that replace them */
    public const TWIG_NAMESPACE = 'Email';

    /** The "template" of a component that writes its HTML in PHP */
    public const IN_PHP = '';

    /**
     * @return array<string, string> name → template; self::IN_PHP for a built-in component
     */
    public static function templates(): array
    {
        $templates = [];
        foreach (BuiltinComponents::names() as $name) {
            $templates[$name] = self::IN_PHP;
        }

        return $templates;
    }
}

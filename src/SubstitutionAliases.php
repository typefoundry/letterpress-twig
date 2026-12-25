<?php

namespace Typefoundry\Letterpress\Twig;

/**
 * How {{ }} and {% %} of the sending service (simple, Liquid) are written in a Twig e-mail template:
 * Twig keeps its own syntax, and [[Name]] / [% if x %] become {{Name}} / {% if x %} of the built e-mail.
 *
 * The aliases are turned into text at compile time (Twig "verbatim"), so {{ }} of the built e-mail comes only
 * from the template itself, never from the rendered data.
 */
final readonly class SubstitutionAliases
{
    /** What the aliases are replaced with */
    public const VARIABLE = ['{{', '}}'];
    public const BLOCK = ['{%', '%}'];

    /**
     * @param list<string> $variable a pair: open and close, checked here as it comes from the configuration
     * @param list<string> $block
     */
    public function __construct(
        public array $variable = ['[[', ']]'],
        public array $block = ['[%', '%]'],
    ) {
        foreach ([$variable, $block] as $pair) {
            if (2 !== \count($pair) || '' === $pair[0] || '' === $pair[1]) {
                throw new \InvalidArgumentException('An alias must be a pair of non-empty strings');
            }
        }
        if ($variable[0] === $block[0]) {
            throw new \InvalidArgumentException('The variable and block aliases must start differently');
        }
    }
}

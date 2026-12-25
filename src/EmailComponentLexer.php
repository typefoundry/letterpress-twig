<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Environment;
use Twig\Lexer;
use Twig\Source;
use Twig\TokenStream;

/**
 * Lexer of the e-mail Twig environment: <…> tags and substitution aliases are rewritten into Twig first.
 */
final class EmailComponentLexer extends Lexer
{
    public function __construct(
        Environment $env,
        private readonly ComponentPreLexer $preLexer = new ComponentPreLexer(),
    ) {
        parent::__construct($env);
    }

    public function tokenize(Source $source): TokenStream
    {
        return parent::tokenize(new Source(
            $this->preLexer->preLex($source->getCode(), $source, true),
            $source->getName(),
            $source->getPath(),
        ));
    }
}

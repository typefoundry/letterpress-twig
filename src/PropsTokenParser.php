<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Node\Node;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;

/**
 * {% props href, size = 'md' %} in the template of an anonymous component: the props it takes.
 * A prop without a default is required; the declared props are removed from "attributes".
 * The given props that are not declared are checked (PropsChecker): a typo would be an HTML attribute silently.
 */
final class PropsTokenParser extends AbstractTokenParser
{
    public function parse(Token $token): Node
    {
        $stream = $this->parser->getStream();

        $names = [];
        $defaults = [];
        // {% props %} without names: a component without props, every given one is checked as an HTML attribute
        if ($stream->nextIf(Token::BLOCK_END_TYPE)) {
            return new PropsNode([], [], $token->getLine());
        }
        do {
            $name = (string) $stream->expect(Token::NAME_TYPE)->getValue();
            if ($stream->nextIf(Token::OPERATOR_TYPE, '=')) {
                $defaults[$name] = $this->parser->parseExpression();
            }
            $names[] = $name;
        } while ($stream->nextIf(Token::PUNCTUATION_TYPE, ','));

        $stream->expect(Token::BLOCK_END_TYPE);

        return new PropsNode($names, $defaults, $token->getLine());
    }

    public function getTag(): string
    {
        return 'props';
    }
}

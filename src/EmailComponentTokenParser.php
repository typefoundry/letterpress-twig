<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Node\BlockNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;

/**
 * {% email_component 'Name' 'place' with { props } %} ... {% end_email_component %}, written by ComponentPreLexer
 * from <Name>. Works as "embed": the body is a template that extends the template of the component,
 * so its blocks ("content" and <twig:block>) replace the blocks of the component template.
 */
final class EmailComponentTokenParser extends AbstractTokenParser
{
    public const TAG = 'email_component';
    public const END_TAG = 'end_email_component';

    public function parse(Token $token): Node
    {
        $stream = $this->parser->getStream();
        $line = $token->getLine();

        $name = (string) $stream->expect(Token::STRING_TYPE)->getValue();
        $place = $stream->nextIf(Token::STRING_TYPE)?->getValue();
        $props = $stream->nextIf(Token::NAME_TYPE, 'with') ? $this->parser->parseExpression() : null;
        $stream->expect(Token::BLOCK_END_TYPE);

        // The parent of the body is the component template: known only at render, so taken from the context
        $stream->injectTokens([
            new Token(Token::BLOCK_START_TYPE, '', $line),
            new Token(Token::NAME_TYPE, 'extends', $line),
            new Token(Token::NAME_TYPE, EmailComponentNode::PARENT_VARIABLE, $line),
            new Token(Token::BLOCK_END_TYPE, '', $line),
        ]);

        $module = $this->parser->parse($stream, static fn (Token $token): bool => $token->test(self::END_TAG), true);
        // The blocks of the body see the variables of the template they are written in first (OuterScopeNode)
        foreach ($module->getNode('blocks') as $wrapper) {
            // The parser keeps each block in a BodyNode
            foreach ($wrapper instanceof BlockNode ? [$wrapper] : $wrapper as $block) {
                if ($block instanceof BlockNode) {
                    $block->setNode('body', new Nodes([new OuterScopeNode([], [], $block->getTemplateLine()), $block->getNode('body')]));
                }
            }
        }
        $this->parser->embedTemplate($module);
        $stream->expect(Token::BLOCK_END_TYPE);

        return new EmailComponentNode(
            $name,
            $module->getTemplateName() ?? '',
            (int) $module->getAttribute('index'),
            $props,
            $line,
            null !== $place ? (string) $place : null,
        );
    }

    public function getTag(): string
    {
        return self::TAG;
    }
}

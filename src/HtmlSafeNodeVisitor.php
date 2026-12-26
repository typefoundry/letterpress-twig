<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Environment;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Filter\EscapeFilter;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Typefoundry\Letterpress\Syntax\DataEscaper;

/**
 * What is safe for "html" is safe in an e-mail: {{ text|nl2br }}, {{ name|e }}, the filters and the functions of an
 * application with is_safe: ['html']. Twig knows the strategy of the e-mails by its name only ("email_html") and would
 * escape their HTML once more: <br /> as a text. In place of that the constructions of the template engine of the
 * e-mail alone are neutralized. After the visitor of Twig that adds the escaping.
 *
 * @internal
 */
final class HtmlSafeNodeVisitor implements NodeVisitorInterface
{
    public const FILTER = 'email_neutralize_html';

    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if (!$node instanceof EscapeFilter || !$this->isAutomatic($node)) {
            return $node;
        }
        $expression = $node->getNode('node');
        if (!$expression instanceof AbstractExpression || !$this->isHtml($expression)) {
            return $node;
        }

        return new FilterExpression($expression, $env->getFilter(self::FILTER) ?? throw new \LogicException('The extension of the e-mails is not in this environment.'), new Nodes(), $node->getTemplateLine());
    }

    public function getPriority(): int
    {
        return 1;
    }

    /** The escaping Twig adds: escape('email_html', null, true) */
    private function isAutomatic(EscapeFilter $filter): bool
    {
        $arguments = $filter->getNode('arguments');
        $strategy = $arguments->hasNode('0') ? $arguments->getNode('0') : null;
        $automatic = $arguments->hasNode('2') ? $arguments->getNode('2') : null;

        return $strategy instanceof ConstantExpression && DataEscaper::STRATEGY === $strategy->getAttribute('value')
            && $automatic instanceof ConstantExpression && true === $automatic->getAttribute('value');
    }

    private function isHtml(AbstractExpression $expression): bool
    {
        if ((!$expression instanceof FilterExpression && !$expression instanceof FunctionExpression) || !$expression->hasAttribute('twig_callable')) {
            return false;
        }
        $callable = $expression->getAttribute('twig_callable');
        if (!$callable instanceof TwigFilter && !$callable instanceof TwigFunction) {
            return false;
        }

        return \in_array('html', $callable->getSafe($expression->getNode('arguments')) ?? [], true);
    }
}

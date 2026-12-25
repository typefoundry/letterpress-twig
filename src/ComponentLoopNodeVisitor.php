<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Environment;
use Twig\Node\ForNode;
use Twig\Node\Node;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * {% for %} keeps "loop" for the <…> components inside it: their body is a template of its own ("embed"),
 * so the optimizer of Twig does not see {{ loop.index }} there and removes the variable, as it does not for
 * {% embed %}. Runs after the optimizer.
 *
 * @internal
 */
final class ComponentLoopNodeVisitor implements NodeVisitorInterface
{
    /** @var list<ForNode> */
    private array $loops = [];

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ForNode) {
            $this->loops[] = $node;
        } elseif ($node instanceof EmailComponentNode) {
            foreach ($this->loops as $loop) {
                $loop->setAttribute('with_loop', true);
            }
        }

        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ForNode) {
            array_pop($this->loops);
        }

        return $node;
    }

    public function getPriority(): int
    {
        // After the OptimizerNodeVisitor (255)
        return 256;
    }
}

<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Error\RuntimeError;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Node;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Component\ComponentContextFactory;

#[YieldReady]
final class PropsNode extends Node
{
    /**
     * @param list<string>                      $names
     * @param array<string, AbstractExpression> $defaults
     */
    public function __construct(array $names, array $defaults, int $lineno)
    {
        parent::__construct($defaults, ['names' => $names], $lineno);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->addDebugInfo($this);

        /** @var list<string> $names */
        $names = $this->getAttribute('names');

        // In a component: the props given to its tag, so a variable of the outer template with the same name
        // is not taken for a prop; elsewhere: the context
        $passedProps = $compiler->getVarName();
        $compiler
            ->write(\sprintf('$%s = $context[', $passedProps))
            ->string(ComponentContextFactory::PASSED_PROPS_VARIABLE)
            ->raw("] ?? null;\n");

        foreach ($names as $name) {
            $compiler
                ->write(\sprintf('if (null !== $%1$s ? !\in_array(', $passedProps))
                ->string($name)
                ->raw(\sprintf(', $%s, true) : !\array_key_exists(', $passedProps))
                ->string($name)
                ->raw(", \$context)) {\n")
                ->indent();

            if ($this->hasNode($name)) {
                $compiler
                    ->write('$context[')
                    ->string($name)
                    ->raw('] = ')
                    ->subcompile($this->getNode($name))
                    ->raw(";\n");
            } else {
                $compiler
                    ->write(\sprintf('throw new \%s(', RuntimeError::class))
                    ->string(\sprintf('E-mail component requires the "%s" prop', $name))
                    ->raw(', ')
                    ->repr($this->getTemplateLine())
                    ->raw(", \$this->getSourceContext());\n");
            }

            $compiler->outdent()->write("}\n");
        }

        // The mistakes that would pass silently: a string for a true/false prop, a prop the component does not have
        $booleans = [];
        foreach ($names as $name) {
            if ($this->hasNode($name)) {
                $default = $this->getNode($name);
                if ($default instanceof ConstantExpression && \is_bool($default->getAttribute('value'))) {
                    $booleans[] = $name;
                }
            }
        }
        $compiler
            ->write(\sprintf('if (null !== $%s) {', $passedProps)."\n")
            ->indent()
            ->write(\sprintf('$context = $this->env->getExtension(\\%s::class)->checkProps($context, ', EmailComponentExtension::class))
            ->repr($names)
            ->raw(', ')
            ->repr($booleans)
            ->raw(");\n")
            ->outdent()
            ->write("}\n");

        $compiler
            ->write(\sprintf("if ((\$context['attributes'] ?? null) instanceof \\%s) {\n", ComponentAttributes::class))
            ->indent()
            ->write("\$context['attributes'] = \$context['attributes']->without(");

        foreach ($names as $index => $name) {
            $compiler->raw($index > 0 ? ', ' : '')->string($name);
        }

        $compiler->raw(");\n")->outdent()->write("}\n");
    }
}

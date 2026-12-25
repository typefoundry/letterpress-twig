<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Node;
use Twig\Node\NodeOutputInterface;

/**
 * Renders the embedded body of {% email_component %} with the context the component builds
 * (EmailComponentExtension::createComponentContext): its variables, "this", "attributes" and the parent template.
 * A component that writes its HTML in PHP (RendersHtml of letterpress) gets the body as its children.
 * The render is timed by the ComponentProfiler of the extension.
 */
#[YieldReady]
final class EmailComponentNode extends Node implements NodeOutputInterface
{
    /** Context variable with the component template, the parent of the embedded body */
    public const PARENT_VARIABLE = '__email_component_template';

    public function __construct(
        string $component,
        string $embeddedTemplateName,
        int $embeddedTemplateIndex,
        ?AbstractExpression $props,
        int $lineno,
        ?string $place = null,
    ) {
        parent::__construct(
            null !== $props ? ['props' => $props] : [],
            [
                'component' => $component,
                'embedded_template' => $embeddedTemplateName,
                'embedded_index' => $embeddedTemplateIndex,
                // Of the tag in its template: TagTrace
                'place' => $place,
            ],
            $lineno,
        );
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->addDebugInfo($this);

        $componentContext = $compiler->getVarName();
        $extension = $compiler->getVarName();

        $compiler
            ->write(\sprintf('$%s = $this->env->getExtension(', $extension))
            ->string(EmailComponentExtension::class)
            ->raw(");\n")
            // Timed from here: mount() of a component with a class can take long (a repository, an HTTP call)
            ->write(\sprintf('$%s->enterComponent(', $extension))
            ->string($this->getAttribute('component'))
            ->raw(");\n")
            ->write("try {\n")
            ->indent()
            ->write(\sprintf('$%s = $%s->createComponentContext(', $componentContext, $extension))
            ->string($this->getAttribute('component'))
            ->raw(', ');

        if ($this->hasNode('props')) {
            $compiler->subcompile($this->getNode('props'));
        } else {
            $compiler->raw('[]');
        }

        $component = $compiler->getVarName();
        $compiler
            ->raw(", \$context);\n")
            // A component that writes its HTML in PHP (RendersHtml): the body is its children, rendered when it asks
            ->write(\sprintf('if (null !== ($%s = $%s->phpComponent($%s))) {', $component, $extension, $componentContext)."\n")
            ->indent()
            ->write(\sprintf('$%s[', $componentContext))
            ->string(self::PARENT_VARIABLE)
            ->raw(\sprintf('] = $%s->childrenTemplate($this->env);', $extension)."\n")
            ->write(\sprintf('yield $%s->renderPhpComponent($%s, $%s, function (array $__email_body): string {', $extension, $component, $componentContext)."\n")
            ->indent()
            ->write('return $this->load(')
            ->string($this->getAttribute('embedded_template'))
            ->raw(', ')
            ->repr($this->getTemplateLine())
            ->raw(', ')
            ->repr($this->getAttribute('embedded_index'))
            ->raw(")->unwrap()->render(\$__email_body);\n")
            ->outdent()
            ->write('}, ')
            ->repr($this->getAttribute('place'))
            ->raw(");\n")
            ->outdent()
            ->write("} else {\n")
            ->indent()
            ->write(\sprintf('$%s = $this->load(', $component))
            ->string($this->getAttribute('embedded_template'))
            ->raw(', ')
            ->repr($this->getTemplateLine())
            ->raw(', ')
            ->repr($this->getAttribute('embedded_index'))
            ->raw(")->unwrap();\n")
            // {{ content }} and {{ slots.x }} in the template of the component
            ->write(\sprintf('$%1$s = $%2$s->withSlots($%1$s, $%3$s);', $componentContext, $extension, $component)."\n")
            ->write(\sprintf('yield from $%s->traced($%s->yield($%s), ', $extension, $component, $componentContext))
            ->repr($this->getAttribute('place'))
            ->raw(");\n")
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("} finally {\n")
            ->indent()
            ->write(\sprintf("\$%s->leaveComponent();\n", $extension))
            ->outdent()
            ->write("}\n");
    }
}

<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/**
 * At the start of a block of the body of a component (its content, a <twig:block>): the variables of the
 * template the body is written in win over the ones of the component. In.
 *
 *     {% for row in rows %}<Row><Column>{{ row.title }}</Column></Row>{% endfor %}
 *
 * "row" is the one of the loop, not the variable of the same name of the template of <Column>; so are a
 * "width" or a "background" of the template next to the props of <Section>. What only the component has
 * stays seen. The variables of the engine (__email_*: the width of a row, its columns) are the component's.
 */
#[YieldReady]
final class OuterScopeNode extends Node
{
    public function compile(Compiler $compiler): void
    {
        $compiler
            ->write("if (isset(\$context['outerScope']) && \\is_array(\$context['outerScope'])) {\n")
            ->indent()
            ->write("foreach (\$context['outerScope'] as \$__email_name => \$__email_value) {\n")
            ->indent()
            ->write("if (!\\str_starts_with((string) \$__email_name, '__email_') && 'outerScope' !== \$__email_name) {\n")
            ->indent()
            ->write("\$context[\$__email_name] = \$__email_value;\n")
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("}\n")
            ->write("unset(\$__email_name, \$__email_value);\n")
            // The content of the component is not the content of its body: {{ content }} there is the outer one
            ->write("foreach (['content', 'slots'] as \$__email_name) {\n")
            ->indent()
            ->write('if (($context[$__email_name] ?? null) instanceof \\'.Slot::class.' || ($context[$__email_name] ?? null) instanceof \\'.Slots::class.") {\n")
            ->indent()
            ->write("if (\\array_key_exists(\$__email_name, \$context['outerScope'])) {\n")
            ->indent()
            ->write("\$context[\$__email_name] = \$context['outerScope'][\$__email_name];\n")
            ->outdent()
            ->write("} else {\n")
            ->indent()
            ->write("unset(\$context[\$__email_name]);\n")
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("}\n")
            ->write("unset(\$__email_name);\n")
            ->outdent()
            ->write("}\n");
    }
}

<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Template;

/**
 * The content of a component, or one of its <Slot>, in the template of the component: {{ content }},
 * {{ slots.footer }}. Rendered where it is printed, with the layout of that place (the width of the box it is in,
 * its color, its gap), and with the variables of the template the content is written in.
 *
 * {% if content is not empty %}: whether the tag of the component has content, without rendering it.
 *
 * @internal
 */
final class Slot implements \Countable, \Stringable
{
    private bool $rendering = false;

    /**
     * @param array<string, mixed> $context the context of the component, before its slots: the one of its body
     */
    public function __construct(
        private readonly Template $body,
        private readonly string $name,
        private readonly array $context,
        private readonly EmailComponentExtension $extension,
    ) {
    }

    public function __toString(): string
    {
        if (!$this->body->hasBlock($this->name, $this->context)) {
            return '';
        }
        if ($this->rendering) {
            throw new \LogicException(\sprintf('The slot "%s" of the component <%s> is printed inside itself', $this->name, (string) ($this->context[EmailComponentExtension::COMPONENT_VARIABLE] ?? '')));
        }
        $this->rendering = true;
        try {
            return $this->body->renderBlock($this->name, [...$this->context, ...$this->extension->currentLayout()]);
        } finally {
            $this->rendering = false;
        }
    }

    /**
     * 1 when the tag of the component gives it, 0 otherwise: {% if content is empty %}.
     */
    public function count(): int
    {
        return \array_key_exists($this->name, $this->body->getBlocks()) ? 1 : 0;
    }
}

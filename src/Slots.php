<?php

namespace Typefoundry\Letterpress\Twig;

use Twig\Template;

/**
 * The <Slot name="..."> of a component, in its template: {{ slots.footer }}, nothing when the tag does not give it;
 * {% if slots.footer is not empty %} when it does.
 *
 * @internal
 *
 * @implements \ArrayAccess<string, Slot>
 */
final class Slots implements \ArrayAccess
{
    /**
     * @param array<string, mixed> $context the context of the component, before its slots
     */
    public function __construct(
        private readonly Template $body,
        private readonly array $context,
        private readonly EmailComponentExtension $extension,
    ) {
    }

    public function __isset(string $name): bool
    {
        return \array_key_exists($name, $this->body->getBlocks());
    }

    public function __get(string $name): Slot
    {
        return new Slot($this->body, $name, $this->context, $this->extension);
    }

    /**
     * {{ slots.footer }} of a slot the tag does not give: an empty one (strict variables of Twig ask a method).
     *
     * @param array<mixed> $arguments
     */
    public function __call(string $name, array $arguments): Slot
    {
        return $this->__get($name);
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->__isset((string) $offset);
    }

    public function offsetGet(mixed $offset): Slot
    {
        return $this->__get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('The slots of a component are read only');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('The slots of a component are read only');
    }
}

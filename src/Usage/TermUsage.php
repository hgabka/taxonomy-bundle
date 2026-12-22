<?php

namespace Hgabka\TaxonomyBundle\Usage;

/**
 * Where a term is used: a field of an entity, and how many entities have the term in it.
 */
final readonly class TermUsage
{
    /**
     * @param class-string $class the entity
     * @param string       $field the property
     */
    public function __construct(
        public string $class,
        public string $field,
        public int $count,
    ) {
    }

    /**
     * The entity without its namespace ("Article").
     */
    public function getEntityName(): string
    {
        $parts = explode('\\', $this->class);

        return end($parts);
    }
}

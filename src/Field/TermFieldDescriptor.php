<?php

namespace Hgabka\TaxonomyBundle\Field;

use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;
use InvalidArgumentException;

/**
 * A field of an entity that holds terms: what the form, the editors, the lists and the API need to know about it.
 */
final readonly class TermFieldDescriptor
{
    /**
     * @param class-string $class    the entity
     * @param string       $field    the property
     * @param string       $taxonomy the code of the taxonomy
     * @param bool         $multiple does it hold many terms (a collection) or one
     * @param null|int     $max      the most terms, null: no limit (always null for a field of one term)
     * @param bool         $external the entity has no property for it: the terms are kept as TermAssignment rows (see the
     *                               external_fields configuration)
     */
    public function __construct(
        public string $class,
        public string $field,
        public string $taxonomy,
        public bool $multiple,
        public ?int $max,
        public ?bool $allowCreate,
        public bool $onlyLeaves,
        public bool $external = false,
    ) {
    }

    /**
     * @param class-string $class
     */
    public static function fromConstraint(string $class, string $field, TermField $constraint, bool $multiple): self
    {
        return new self($class, $field, $constraint->taxonomy, $multiple, $constraint->max, $constraint->allowCreate, $constraint->onlyLeaves);
    }

    /**
     * May the editor create terms on the fly in this field: the field says, else the taxonomy.
     */
    public function isAllowCreate(TaxonomyDefinition $taxonomy): bool
    {
        return $this->allowCreate ?? $taxonomy->isAllowCreate();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function toConstraint(): TermField
    {
        return new TermField($this->taxonomy, $this->max, $this->allowCreate, $this->onlyLeaves);
    }

    public function getLabel(): string
    {
        return $this->class . '::' . $this->field;
    }
}

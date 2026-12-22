<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * The place of a term in the tree of its taxonomy (see TermDepthRule): the parent is of the same taxonomy, not the term
 * itself or one of its descendants, and the term with its descendants is not deeper than the max_depth of the taxonomy.
 */
#[Attribute(Attribute::TARGET_CLASS)]
class TermDepth extends Constraint
{
    public function getTargets(): string|array
    {
        return self::CLASS_CONSTRAINT;
    }
}

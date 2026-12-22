<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * A term has a title in at least one language: it exists in the languages it has a title in, and in none it is not there
 * at all. (The hidden root of a tree has no title.)
 */
#[Attribute(Attribute::TARGET_CLASS)]
class TermTitled extends Constraint
{
    public string $message = 'hg_taxonomy.validation.title_required';

    public function getTargets(): string|array
    {
        return self::CLASS_CONSTRAINT;
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * The slug of a term in a language: lower case letters and digits with dashes between them, and not the slug of another
 * term of the taxonomy in the same language. (An empty slug is made from the title when the term is saved.)
 */
#[Attribute(Attribute::TARGET_CLASS)]
class UniqueTermSlug extends Constraint
{
    public const string FORMAT = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public string $takenMessage = 'hg_taxonomy.validation.slug_taken';

    public string $formatMessage = 'hg_taxonomy.validation.slug_format';

    public function getTargets(): string|array
    {
        return self::CLASS_CONSTRAINT;
    }
}

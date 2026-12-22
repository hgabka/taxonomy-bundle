<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

use Hgabka\TaxonomyBundle\Entity\Term;

/**
 * The term of the slug of a request, and the slug it should have been asked with: the slug of a term is of a language, a
 * slug of another language of the term finds it too, and then the right slug is the one of the language of the request.
 */
final readonly class ResolvedTerm
{
    public function __construct(
        public Term $term,
        public string $canonicalSlug,
        public bool $redirect,
    ) {
    }
}

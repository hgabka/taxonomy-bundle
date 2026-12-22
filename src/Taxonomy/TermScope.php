<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

/**
 * Which entities belong to a term: the ones that have the term and the ones of its descendants (the entity of a
 * subterm is in the term above it: "Női parfüm" is in "Parfüm"), or only the ones that have this very term. It does not
 * go the other way: what has only the general term is not in its subterms.
 */
enum TermScope: string
{
    case Subtree = 'subtree';

    case Exact = 'exact';
}

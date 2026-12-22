<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

/**
 * Many terms in a filter: the entities that belong to any of them, or to all of them.
 */
enum TermMatch: string
{
    case Any = 'any';

    case All = 'all';
}

<?php

namespace Hgabka\TaxonomyBundle\Api;

use Hgabka\TaxonomyBundle\Entity\Term;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adds fields of the project to the headless API form of a term (an icon, a colour, something from an entity of the
 * project): the keys it gives are added to the ones of the bundle, they never replace them.
 *
 * Implementations are picked up by autoconfiguration (tag "hgabka_taxonomy.term_normalizer"). Every normalizer that
 * supports a term adds its keys (unlike the pageparts, where the first one wins: here it is an extension).
 */
#[AutoconfigureTag('hgabka_taxonomy.term_normalizer')]
interface TermNormalizerInterface
{
    public function supports(Term $term): bool;

    /**
     * @return array<string, mixed>
     */
    public function normalize(Term $term, string $locale): array;
}

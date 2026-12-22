<?php

namespace Hgabka\TaxonomyBundle\Attribute;

use Attribute;
use Hgabka\TaxonomyBundle\Controller\ArgumentResolver\TermValueResolver;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;

/**
 * An argument of a controller that is the term of a slug of the route:
 *
 *     #[Route('/tag/{slug}')]
 *     public function tag(#[MapTerm('blog_topic')] Term $term): Response
 *
 * The term is the one of the slug in the language of the request, in the taxonomy. An unknown slug, a term that is offline
 * (or below one) and a term that has no title in the language are a 404; the slug of another language of the term (or a
 * term that has no slug in this one but the request asked for the slug of another) goes to the right slug with a 301.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
class MapTerm extends ValueResolver
{
    /**
     * @param string $taxonomy  the code of the taxonomy
     * @param string $parameter the parameter of the route that holds the slug
     */
    public function __construct(
        public readonly string $taxonomy,
        public readonly string $parameter = 'slug',
        bool $disabled = false,
    ) {
        parent::__construct(TermValueResolver::class, $disabled);
    }
}

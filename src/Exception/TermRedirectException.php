<?php

namespace Hgabka\TaxonomyBundle\Exception;

use RuntimeException;

/**
 * The request asked for the term with a slug that is not the right one (it is the one of another language of the term): the
 * page is at another address. An argument of a controller cannot redirect, so it says it with this, and the
 * TermRedirectListener turns it into a 301.
 */
class TermRedirectException extends RuntimeException
{
    /**
     * @param array<string, mixed> $parameters the parameters of the route, with the right slug
     * @param array<string, mixed> $query      the query of the request, it stays
     */
    public function __construct(
        public readonly string $route,
        public readonly array $parameters,
        public readonly array $query = [],
    ) {
        parent::__construct('The term is at the address of its slug in the language of the request.');
    }
}

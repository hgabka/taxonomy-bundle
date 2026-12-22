<?php

namespace Hgabka\TaxonomyBundle\Exception;

use InvalidArgumentException;

/**
 * A taxonomy code that is not in the configuration (hgabka_taxonomy.taxonomies).
 */
class UnknownTaxonomyException extends InvalidArgumentException
{
    /**
     * @param list<string> $known
     */
    public static function forCode(string $code, array $known): self
    {
        return new self(sprintf(
            'The taxonomy "%s" is not configured (hgabka_taxonomy.taxonomies). Known taxonomies: %s.',
            $code,
            [] === $known ? 'none' : implode(', ', $known),
        ));
    }
}

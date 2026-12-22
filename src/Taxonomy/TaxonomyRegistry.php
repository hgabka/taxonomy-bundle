<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use InvalidArgumentException;

/**
 * The taxonomies of the configuration (hgabka_taxonomy.taxonomies), by their codes.
 */
final class TaxonomyRegistry
{
    /** @var array<string, TaxonomyDefinition> */
    private array $definitions = [];

    /**
     * @param array<string, array<string, mixed>> $taxonomies code => the configured item
     *
     * @throws InvalidArgumentException
     */
    public function __construct(array $taxonomies = [])
    {
        foreach ($taxonomies as $code => $config) {
            $this->definitions[(string) $code] = TaxonomyDefinition::fromConfig((string) $code, $config);
        }
    }

    public function has(string $code): bool
    {
        return isset($this->definitions[$code]);
    }

    /**
     * @throws UnknownTaxonomyException
     */
    public function get(string $code): TaxonomyDefinition
    {
        return $this->definitions[$code] ?? throw UnknownTaxonomyException::forCode($code, $this->codes());
    }

    /**
     * @return array<string, TaxonomyDefinition> in the order of the configuration
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map(strval(...), array_keys($this->definitions));
    }
}

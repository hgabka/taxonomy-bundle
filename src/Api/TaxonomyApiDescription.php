<?php

namespace Hgabka\TaxonomyBundle\Api;

use Hgabka\NodeBundle\Api\OpenApi\OpenApiProviderInterface;

/**
 * The taxonomy endpoints in the OpenAPI description of the node bundle. The schemas follow TermSerializer.
 */
final readonly class TaxonomyApiDescription implements OpenApiProviderInterface
{
    private const array STRING = ['type' => 'string'];

    private const array INTEGER = ['type' => 'integer'];

    private const array NULLABLE_STRING = ['type' => ['string', 'null']];

    public function getOperations(): array
    {
        $locale = ['name' => 'locale', 'schema' => self::STRING];

        return [
            'hgabka_taxonomy_api_taxonomies' => $this->operation('The taxonomies', 'TaxonomyList', [
                ['name' => 'locale', 'description' => 'the language of the names; by default the default language', 'schema' => self::STRING],
            ]),
            'hgabka_taxonomy_api_terms' => $this->operation('The terms of a taxonomy', 'TermList', [
                $locale,
                ['name' => 'tree', 'description' => '1: a tree (each term has "children") instead of a list', 'schema' => ['type' => 'string', 'enum' => ['1', 'true']]],
            ]),
            'hgabka_taxonomy_api_term' => $this->operation('A term by its slug', 'Term', [$locale]),
        ];
    }

    public function getSchemas(): array
    {
        $summaries = ['type' => 'array', 'items' => $this->ref('TermSummary')];
        $summary = [
            'id' => self::INTEGER,
            'taxonomy' => self::STRING,
            'title' => self::NULLABLE_STRING,
            'slug' => self::NULLABLE_STRING,
            'path' => self::STRING,
        ];

        return [
            'TaxonomyList' => $this->object(['locale' => self::STRING, 'taxonomies' => ['type' => 'array', 'items' => $this->object([
                'code' => self::STRING,
                'name' => self::STRING,
                'maxDepth' => ['type' => ['integer', 'null']],
                'hierarchical' => ['type' => 'boolean'],
            ])]]),
            'TermSummary' => $this->object($summary),
            'TermNode' => $this->object($summary + [
                'level' => self::INTEGER,
                'children' => ['type' => 'array', 'items' => $this->ref('TermNode')],
            ], ['children']),
            'TermList' => $this->object([
                'taxonomy' => self::STRING,
                'locale' => self::STRING,
                'terms' => ['type' => 'array', 'items' => $this->ref('TermNode')],
            ]),
            'Term' => $this->object($summary + [
                'locale' => self::STRING,
                'level' => self::INTEGER,
                'parentId' => ['type' => ['integer', 'null']],
                'translations' => ['type' => 'object', 'description' => 'locale => title and slug', 'additionalProperties' => $this->object(['title' => self::NULLABLE_STRING, 'slug' => self::NULLABLE_STRING])],
                'canonicalSlug' => self::STRING,
                'ancestors' => $summaries,
                'children' => $summaries,
            ]),
        ];
    }

    /**
     * @param list<array<string, mixed>> $parameters
     *
     * @return array<string, mixed>
     */
    private function operation(string $summary, string $schema, array $parameters): array
    {
        return [
            'summary' => $summary,
            'tags' => ['taxonomies'],
            'parameters' => $parameters,
            'responses' => [
                '200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => $this->ref($schema)]]],
                '404' => ['description' => 'Unknown taxonomy or term, or the language is not enabled'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $optional
     *
     * @return array<string, mixed>
     */
    private function object(array $properties, array $optional = []): array
    {
        return ['type' => 'object', 'required' => array_values(array_diff(array_keys($properties), $optional)), 'properties' => $properties];
    }

    /**
     * @return array{'$ref': string}
     */
    private function ref(string $schema): array
    {
        return ['$ref' => '#/components/schemas/' . $schema];
    }
}

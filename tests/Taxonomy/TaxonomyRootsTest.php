<?php

namespace Hgabka\TaxonomyBundle\Tests\Taxonomy;

use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRoots;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TaxonomyRootsTest extends OrmTestCase
{
    public function testTheRootIsMadeForTheOneWhoMayCreate(): void
    {
        $root = $this->roots()->forTaxonomy('tags', true);

        self::assertNotNull($root);
        self::assertNotNull($root->getId());
        self::assertSame($root, $this->terms->findRoot('tags'));
    }

    public function testTheExistingRootIsGivenWhoeverAsks(): void
    {
        $existing = $this->terms->getOrCreateRoot('tags');

        self::assertSame($existing, $this->roots()->forTaxonomy('tags', false));
        self::assertSame($existing, $this->roots()->forTaxonomy('tags', true));
    }

    public function testWhoMayNotCreateGetsNothingAndMakesNothing(): void
    {
        self::assertNull($this->roots()->forTaxonomy('tags', false));
        self::assertNull($this->terms->findRoot('tags'), 'no root was made');
    }

    public function testAnUnknownTaxonomyIsRefused(): void
    {
        $this->expectException(UnknownTaxonomyException::class);

        $this->roots()->forTaxonomy('nothing', true);
    }

    private function roots(): TaxonomyRoots
    {
        return new TaxonomyRoots($this->terms, $this->taxonomies);
    }
}

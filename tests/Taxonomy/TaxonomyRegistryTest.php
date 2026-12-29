<?php

namespace Hgabka\TaxonomyBundle\Tests\Taxonomy;

use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class TaxonomyRegistryTest extends TestCase
{
    public function testTheTaxonomiesComeInTheOrderOfTheConfiguration(): void
    {
        $registry = new TaxonomyRegistry(['zebra' => [], 'apple' => ['max_depth' => null]]);

        self::assertSame(['zebra', 'apple'], $registry->codes());
        self::assertSame(['zebra', 'apple'], array_keys($registry->all()));
        self::assertTrue($registry->has('apple'));
        self::assertFalse($registry->has('pear'));
        self::assertTrue($registry->get('apple')->isUnlimited());
    }

    public function testAnUnknownCodeNamesTheKnownOnes(): void
    {
        $registry = new TaxonomyRegistry(['blog_topic' => [], 'blog_category' => []]);

        $this->expectException(UnknownTaxonomyException::class);
        $this->expectExceptionMessage('Known taxonomies: blog_topic, blog_category');

        $registry->get('blog_tag');
    }

    public function testAnEmptyRegistryIsFine(): void
    {
        $registry = new TaxonomyRegistry();

        self::assertSame([], $registry->all());
        self::assertSame([], $registry->codes());
    }
}

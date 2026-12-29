<?php

namespace Hgabka\TaxonomyBundle\Tests\Taxonomy;

use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class TaxonomyDefinitionTest extends TestCase
{
    public function testTheDefaultsAreAFlatListWithATagsIcon(): void
    {
        $taxonomy = TaxonomyDefinition::fromConfig('blog_topic', []);

        self::assertSame('blog_topic', $taxonomy->getCode());
        self::assertSame('taxonomy.blog_topic', $taxonomy->getName());
        self::assertTrue($taxonomy->isFlat());
        self::assertFalse($taxonomy->isHierarchical());
        self::assertFalse($taxonomy->isAllowCreate());
        self::assertSame(TaxonomyDefinition::FLAT_ICON, $taxonomy->getIcon());
        self::assertNull($taxonomy->getRole());
    }

    public function testATreeGetsTheSitemapIconUnlessTheIconIsGiven(): void
    {
        self::assertSame(TaxonomyDefinition::TREE_ICON, TaxonomyDefinition::fromConfig('a', ['max_depth' => 2])->getIcon());
        self::assertSame(TaxonomyDefinition::TREE_ICON, TaxonomyDefinition::fromConfig('a', ['max_depth' => null])->getIcon());
        self::assertSame('fa fa-folder', TaxonomyDefinition::fromConfig('a', ['max_depth' => 2, 'icon' => 'fa fa-folder'])->getIcon());
        self::assertSame(TaxonomyDefinition::FLAT_ICON, TaxonomyDefinition::fromConfig('a', ['icon' => ''])->getIcon(), 'an empty icon is the default');
    }

    public function testAnExplicitNullDepthIsUnlimited(): void
    {
        $taxonomy = TaxonomyDefinition::fromConfig('a', ['max_depth' => null]);

        self::assertTrue($taxonomy->isUnlimited());
        self::assertTrue($taxonomy->isHierarchical());
        self::assertNull($taxonomy->getMaxDepth());
    }

    public function testTheLevelsOfAFlatList(): void
    {
        $taxonomy = new TaxonomyDefinition('tags', 'tags', 1);

        self::assertFalse($taxonomy->allowsLevel(0), 'the hidden root is not a place for a term');
        self::assertTrue($taxonomy->allowsLevel(1));
        self::assertFalse($taxonomy->allowsLevel(2));
        self::assertFalse($taxonomy->canHaveChildrenAt(1), 'the terms of a flat list have no children');
    }

    public function testTheLevelsOfATwoLevelTree(): void
    {
        $taxonomy = new TaxonomyDefinition('sections', 'sections', 2);

        self::assertTrue($taxonomy->allowsLevel(1));
        self::assertTrue($taxonomy->allowsLevel(2));
        self::assertFalse($taxonomy->allowsLevel(3));
        self::assertTrue($taxonomy->canHaveChildrenAt(1));
        self::assertFalse($taxonomy->canHaveChildrenAt(2));
    }

    public function testAnUnlimitedTreeAllowsEveryLevel(): void
    {
        $taxonomy = new TaxonomyDefinition('categories', 'categories', null);

        self::assertTrue($taxonomy->allowsLevel(1));
        self::assertTrue($taxonomy->allowsLevel(50));
        self::assertTrue($taxonomy->canHaveChildrenAt(50));
        self::assertFalse($taxonomy->allowsLevel(0));
    }

    public function testTheRoleAndTheNameAreTakenFromTheConfig(): void
    {
        $taxonomy = TaxonomyDefinition::fromConfig('a', ['name' => 'my.key', 'role' => 'ROLE_BLOG', 'allow_create' => true]);

        self::assertSame('my.key', $taxonomy->getName());
        self::assertSame('ROLE_BLOG', $taxonomy->getRole());
        self::assertTrue($taxonomy->isAllowCreate());
    }

    public function testABadCodeIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TaxonomyDefinition('Blog Topic', 'x');
    }

    public function testADepthBelowOneIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TaxonomyDefinition('tags', 'x', 0);
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Tests\Admin;

use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * What the tree editor shows: the titles and the icons of the nodes, the root as the taxonomy, the root that stays.
 *
 * @coversNothing
 */
class TermAdminTreeTest extends OrmTestCase
{
    public function testTheRootOfATreeShowsTheNameOfItsTaxonomy(): void
    {
        $root = $this->node(['lvl' => 0, 'titles' => [], 'taxonomy' => 'sections']);

        self::assertSame('taxonomy.sections', $this->admin()->toStringInTree($root));
    }

    public function testATermShowsItsTitleInTheLanguageOfTheEditor(): void
    {
        self::assertSame('Parfüm', $this->admin('hu')->toStringInTree($this->node()));
        self::assertSame('Perfume', $this->admin('en')->toStringInTree($this->node()));
    }

    public function testATermWithoutATitleInTheLanguageShowsTheFirstOneItHas(): void
    {
        self::assertSame('Parfüm', $this->admin('de')->toStringInTree($this->node()));
        self::assertSame('#7', $this->admin()->toStringInTree($this->node(['titles' => []])));
    }

    public function testTheRootHasTheIconOfTheTaxonomy(): void
    {
        $admin = $this->admin();

        self::assertSame('fa fa-sitemap', $admin->getTreeIcon($this->node(['lvl' => 0, 'taxonomy' => 'categories'])), 'a tree');
        self::assertSame('fa fa-tags', $admin->getTreeIcon($this->node(['lvl' => 0, 'taxonomy' => 'tags'])), 'a flat list');
        self::assertNull($admin->getTreeIcon($this->node(['lvl' => 0, 'taxonomy' => 'nothing'])), 'the default icon of the tree');
    }

    public function testATermIsATagAndAFolderWhenItHasSubterms(): void
    {
        $admin = $this->admin();

        self::assertSame('fa fa-tag', $admin->getTreeIcon($this->node()));
        self::assertSame('fa fa-folder-o', $admin->getTreeIcon($this->node(['rgt' => 7])));
    }

    public function testAnOfflineTermHasABrokenChain(): void
    {
        self::assertSame('fa fa-chain-broken', $this->admin()->getTreeIcon($this->node(['hidden' => true, 'rgt' => 7])));
    }

    public function testTheHiddenRootCannotBeMovedButTheTermsCan(): void
    {
        $root = $this->terms->getOrCreateRoot('tags');
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $admin = $this->admin();

        self::assertFalse($admin->canBeMoved((int) $root->getId()));
        self::assertTrue($admin->canBeMoved((int) $term->getId()));
    }

    public function testTheRootIsShownAsItsTaxonomyEverywhere(): void
    {
        $root = $this->terms->getOrCreateRoot('sections');
        $term = $this->term('sections', ['hu' => 'Blog']);
        $admin = $this->admin();

        self::assertSame('taxonomy.sections', $admin->toString($root));
        self::assertSame('Blog', $admin->toString($term));
    }

    public function testTheTreeShowsHowManyPlacesATermIsUsedIn(): void
    {
        $admin = $this->admin();
        $admin->setUsageCounts([7 => 3]);

        self::assertSame('Parfüm (3)', $admin->toStringInTree($this->node()));
        self::assertSame('Parfüm', $admin->toStringInTree($this->node(['id' => 8])), 'a term that is not used has no number');
    }

    public function testTheMergeNeedsTheDeleteRight(): void
    {
        $mapping = new ReflectionMethod(TermAdmin::class, 'getAccessMapping');

        self::assertSame('DELETE', $mapping->invoke($this->admin())['merge']);
        self::assertSame('REORDER', $mapping->invoke($this->admin())['reorder'], 'what the tree editor has stays');
    }

    private function admin(string $locale = 'hu'): TermAdmin
    {
        $admin = new TermAdmin();
        $admin->setTranslator(new IdentityTranslator());
        $admin->setTaxonomies($this->taxonomies);
        $admin->setTermRepository($this->terms);
        $admin->setRequest(new Request(attributes: ['_locale' => $locale], server: []));
        $admin->getRequest()->setLocale($locale);

        return $admin;
    }

    /**
     * @return array<string, mixed>
     */
    private function node(array $overrides = []): array
    {
        return $overrides + ['id' => 7, 'lvl' => 1, 'lft' => 2, 'rgt' => 3, 'taxonomy' => 'categories', 'titles' => ['hu' => 'Parfüm', 'en' => 'Perfume'], 'hidden' => false];
    }
}

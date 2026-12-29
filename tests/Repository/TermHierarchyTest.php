<?php

namespace Hgabka\TaxonomyBundle\Tests\Repository;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermTranslation;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TermHierarchyTest extends OrmTestCase
{
    public function testTheHierarchyStartsWithTheRootWhichIsLevelZero(): void
    {
        $this->term('categories', ['hu' => 'Parfüm']);

        $root = $this->nodeOf('categories');

        self::assertSame(0, (int) $root['lvl']);
        self::assertSame('categories', $root['taxonomy']);
        self::assertSame([], $root['titles'], 'the root has no title');
        self::assertFalse($root['hidden']);
    }

    public function testTheNodesHaveTheirTitlesInAllTheLanguages(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm', 'en' => 'Perfume']);
        $this->term('categories', ['hu' => 'Női'], $parfum);

        $root = $this->nodeOf('categories');
        $top = $root['__children'][0];

        self::assertSame(['hu' => 'Parfüm', 'en' => 'Perfume'], $top['titles']);
        self::assertSame(['hu' => 'Női'], $top['__children'][0]['titles']);
    }

    public function testAnOfflineTermAndEverythingBelowItIsHidden(): void
    {
        $offline = $this->term('categories', ['hu' => 'Rejtett'], null, false);
        $this->term('categories', ['hu' => 'Gyerek'], $offline);
        $this->term('categories', ['hu' => 'Látszik']);

        $root = $this->nodeOf('categories');
        $byTitle = [];
        $walk = static function (array $nodes) use (&$walk, &$byTitle): void {
            foreach ($nodes as $node) {
                $byTitle[$node['titles']['hu'] ?? 'root'] = $node['hidden'];
                $walk($node['__children'] ?? []);
            }
        };
        $walk([$root]);

        self::assertSame(['root' => false, 'Rejtett' => true, 'Gyerek' => true, 'Látszik' => false], $byTitle);
    }

    public function testAnEmptyTreeIsStillFine(): void
    {
        $root = $this->terms->getOrCreateRoot('tags');

        self::assertSame([], $this->nodeOf('tags')['__children'] ?? []);
        self::assertNotNull($root->getId());
    }

    public function testDeletingATermMovesItsChildrenUp(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->term('categories', ['hu' => 'Virágos'], $noi);
        $this->term('categories', ['hu' => 'Férfi'], $parfum);
        $ekszer = $this->term('categories', ['hu' => 'Ékszer']);
        $this->em->refresh($parfum);

        $this->terms->delete($parfum);

        $titles = array_map(static fn (Term $t): string => ($t->getLevel() ?? 0) . ':' . $t->getTitle('hu'), $this->terms->findByTaxonomy('categories', null, false));
        self::assertEqualsCanonicalizing(['1:Női', '2:Virágos', '1:Férfi', '1:Ékszer'], $titles, 'the children are at the level of the deleted term');
        self::assertTrue($this->terms->verify(), 'the numbers of the tree are right');
        self::assertNotNull($this->em->find(Term::class, $ekszer->getId()));
    }

    public function testDeletingALeafLeavesTheTreeRight(): void
    {
        $a = $this->term('categories', ['hu' => 'A']);
        $b = $this->term('categories', ['hu' => 'B']);
        $this->em->refresh($a);
        $id = $a->getId();

        $this->terms->delete($a);

        self::assertSame(['B'], array_map(static fn (Term $t): ?string => $t->getTitle('hu'), $this->terms->findByTaxonomy('categories', null, false)));
        self::assertTrue($this->terms->verify());
        self::assertNull($this->em->find(Term::class, $id));
        unset($b);
    }

    public function testTheTranslationsOfADeletedTermAreGone(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);
        $this->em->refresh($term);

        $this->terms->delete($term);

        self::assertCount(0, $this->em->getRepository(TermTranslation::class)->findAll());
    }

    public function testTheTreeOfAnotherTaxonomyIsNotTouched(): void
    {
        $tag = $this->term('tags', ['hu' => 'Szépség']);
        $category = $this->term('categories', ['hu' => 'Parfüm']);
        $this->em->refresh($tag);

        $this->terms->delete($tag);

        self::assertSame(['Parfüm'], array_map(static fn (Term $t): ?string => $t->getTitle('hu'), $this->terms->findByTaxonomy('categories', null, false)));
        self::assertNotNull($this->em->find(Term::class, $category->getId()));
        self::assertTrue($this->terms->verify());
    }

    public function testLiftingTheChildrenLeavesTheTermAloneInTheTree(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->term('categories', ['hu' => 'Virágos'], $noi);
        $this->em->refresh($parfum);
        $this->em->refresh($noi);

        $this->terms->liftChildren($noi);

        self::assertSame(1, ($noi->getRight() ?? 0) - ($noi->getLeft() ?? 0), 'the term is a leaf now');
        self::assertSame(0, $this->terms->getSubtreeHeight($noi));
        self::assertSame(['Parfüm' => 1, 'Női' => 2, 'Virágos' => 2], array_column(array_map(static fn (Term $t): array => [$t->getTitle('hu'), $t->getLevel()], $this->terms->findByTaxonomy('categories', null, false)), 1, 0));
        self::assertTrue($this->terms->verify());
    }

    /**
     * @return array<string, mixed>
     */
    private function nodeOf(string $taxonomy): array
    {
        $root = $this->terms->findRoot($taxonomy);
        self::assertNotNull($root);
        $tree = $this->terms->getHierarchy($root, true);
        self::assertIsArray($tree);
        self::assertCount(1, $tree, 'the root only');

        return $tree[0];
    }
}

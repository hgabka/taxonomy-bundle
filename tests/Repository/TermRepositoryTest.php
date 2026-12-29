<?php

namespace Hgabka\TaxonomyBundle\Tests\Repository;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TermRepositoryTest extends OrmTestCase
{
    public function testReadingNeverMakesTheRoot(): void
    {
        self::assertNull($this->terms->findRoot('tags'));
        self::assertSame([], $this->terms->findByTaxonomy('tags'));
        self::assertNull($this->terms->findRoot('tags'), 'no root is an empty tree');
    }

    public function testTheRootIsMadeOnceForATaxonomy(): void
    {
        $root = $this->terms->getOrCreateRoot('tags');
        $again = $this->terms->getOrCreateRoot('tags');
        $other = $this->terms->getOrCreateRoot('categories');

        self::assertSame($root, $again);
        self::assertNotSame($root, $other);
        self::assertNotNull($root->getId());
        self::assertTrue($root->isRoot());
        self::assertSame('tags', $root->getTaxonomy());
        self::assertSame('categories', $other->getTaxonomy());
    }

    public function testNoRootForAnUnknownTaxonomy(): void
    {
        $this->expectException(UnknownTaxonomyException::class);

        $this->terms->getOrCreateRoot('nothing');
    }

    public function testEachTaxonomyHasATreeOfItsOwn(): void
    {
        $a = $this->term('tags', ['hu' => 'Egy']);
        $b = $this->term('categories', ['hu' => 'Kettő']);

        self::assertSame([$a], $this->terms->findByTaxonomy('tags'));
        self::assertSame([$b], $this->terms->findByTaxonomy('categories'));
        self::assertSame(1, $a->getLevel(), 'the root is level 0, the top level is 1');
    }

    public function testTheTreeComesInTheOrderOfTheTreeWithoutTheRoot(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $ferfi = $this->term('categories', ['hu' => 'Férfi'], $parfum);
        $ekszer = $this->term('categories', ['hu' => 'Ékszer']);
        $this->em->clear();

        $titles = array_map(static fn (Term $t): ?string => $t->getTitle('hu'), $this->terms->getTree('categories'));

        self::assertSame(['Parfüm', 'Női', 'Férfi', 'Ékszer'], $titles);
        self::assertSame([$noi->getId(), $ferfi->getId()], array_map(static fn (Term $t): ?int => $t->getId(), array_slice($this->terms->getTree('categories'), 1, 2)));
        unset($ekszer);
    }

    public function testOnlyTheTermsOfTheLanguageAreListed(): void
    {
        $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);
        $this->term('tags', ['en' => 'English only']);
        $this->term('tags', ['hu' => 'Csak magyar']);

        $hu = array_map(static fn (Term $t): ?string => $t->getTitle('hu'), $this->terms->findByTaxonomy('tags', 'hu'));
        $en = array_map(static fn (Term $t): ?string => $t->getTitle('en'), $this->terms->findByTaxonomy('tags', 'en'));

        self::assertSame(['Szépség', 'Csak magyar'], $hu);
        self::assertSame(['Beauty', 'English only'], $en);
        self::assertCount(3, $this->terms->findByTaxonomy('tags'), 'without a language all of them');
        self::assertSame([], $this->terms->findByTaxonomy('tags', 'de'));
    }

    public function testAnOfflineTermIsNotThereForTheSite(): void
    {
        $this->term('tags', ['hu' => 'Látszik']);
        $this->term('tags', ['hu' => 'Rejtett'], null, false);

        self::assertCount(1, $this->terms->findByTaxonomy('tags'));
        self::assertCount(2, $this->terms->findByTaxonomy('tags', null, false), 'the admin sees them all');
    }

    public function testAnOnlineChildBelowAnOfflineParentIsHiddenToo(): void
    {
        $parent = $this->term('categories', ['hu' => 'Rejtett szülő'], null, false);
        $child = $this->term('categories', ['hu' => 'Online gyerek'], $parent);
        $this->term('categories', ['hu' => 'Látszó']);
        $this->em->clear();

        $visible = array_map(static fn (Term $t): ?string => $t->getTitle('hu'), $this->terms->findByTaxonomy('categories'));
        self::assertSame(['Látszó'], $visible);
        self::assertNull($this->terms->findOneBySlug('categories', 'online-gyerek', 'hu'));
        self::assertCount(3, $this->terms->findByTaxonomy('categories', null, false));
        self::assertNotNull($this->terms->findOneBySlug('categories', 'online-gyerek', 'hu', false), 'the admin finds it');
        unset($child);
    }

    public function testASlugFindsTheTermInItsOwnLanguage(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);
        $this->em->clear();

        self::assertSame($term->getId(), $this->terms->findOneBySlug('tags', 'szepseg', 'hu')?->getId());
        self::assertSame($term->getId(), $this->terms->findOneBySlug('tags', 'beauty', 'en')?->getId());
        self::assertNull($this->terms->findOneBySlug('tags', 'szepseg', 'en'), 'a slug is of a language');
        self::assertNull($this->terms->findOneBySlug('categories', 'szepseg', 'hu'), 'and of a taxonomy');
    }

    public function testTheSubtreeIdsAreOfTheTermAndItsDescendants(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $virag = $this->term('categories', ['hu' => 'Virágos'], $noi);
        $ferfi = $this->term('categories', ['hu' => 'Férfi'], $parfum);
        $ekszer = $this->term('categories', ['hu' => 'Ékszer']);
        $this->em->refresh($parfum);
        $this->em->refresh($noi);

        self::assertSame([$parfum->getId(), $noi->getId(), $virag->getId(), $ferfi->getId()], $this->terms->getSubtreeIds($parfum));
        self::assertSame([$noi->getId(), $virag->getId(), $ferfi->getId()], $this->terms->getSubtreeIds($parfum, false));
        self::assertSame([$noi->getId(), $virag->getId()], $this->terms->getSubtreeIds($noi));
        self::assertSame([$ekszer->getId()], $this->terms->getSubtreeIds($ekszer), 'a term without children is its own subtree');
    }

    public function testTheSubtreeLeavesOutWhatIsBelowAnOfflineTerm(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum, false);
        $this->term('categories', ['hu' => 'Virágos'], $noi);
        $ferfi = $this->term('categories', ['hu' => 'Férfi'], $parfum);
        $this->em->refresh($parfum);

        self::assertSame([$parfum->getId(), $ferfi->getId()], $this->terms->getSubtreeIds($parfum));
        self::assertCount(4, $this->terms->getSubtreeIds($parfum, true, false), 'the admin gets all');
    }

    public function testTheAncestorsAreTheTopOneFirstWithoutTheRoot(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $virag = $this->term('categories', ['hu' => 'Virágos'], $noi);
        $this->em->refresh($virag);

        self::assertSame([$parfum->getId(), $noi->getId()], array_map(static fn (Term $t): ?int => $t->getId(), $this->terms->getAncestors($virag)));
        self::assertSame([], $this->terms->getAncestors($parfum), 'the hidden root is not an ancestor');
    }
}

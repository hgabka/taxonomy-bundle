<?php

namespace Hgabka\TaxonomyBundle\Tests\Entity;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use LogicException;

/**
 * @coversNothing
 */
class TermTest extends OrmTestCase
{
    public function testATermExistsInTheLanguagesItHasATitleIn(): void
    {
        $term = new Term('tags');
        $term->setTitle('Szépség', 'hu')->setTitle('Beauty', 'en')->setTitle('', 'de');

        self::assertSame('Szépség', $term->getTitle('hu'));
        self::assertTrue($term->hasTitle('en'));
        self::assertFalse($term->hasTitle('de'), 'an empty title is no title');
        self::assertNull($term->getTitle('fr'), 'there is no fallback to another language');
        self::assertSame(['hu', 'en'], $term->getLocales());
    }

    public function testReadingATitleDoesNotMakeATranslation(): void
    {
        $term = new Term('tags');
        $term->setTitle('Szépség', 'hu');

        $term->getTitle('en');
        $term->getSlug('en');

        self::assertCount(1, $term->getTranslations(), 'reading is not translate(), it makes nothing');
    }

    public function testTheAnyTitleFallsBackForTheAdminOnly(): void
    {
        $term = new Term('tags');
        $term->setTitle('Beauty', 'en');

        self::assertNull($term->getTitle('hu'));
        self::assertSame('Beauty', $term->getAnyTitle('hu'));
        self::assertSame('Beauty', (string) $term);
    }

    public function testAnEmptySlugIsNullAndTheTitleIsTrimmed(): void
    {
        $term = new Term('tags');
        $term->setTitle('  Szépség ', 'hu')->setSlug('  ', 'hu');

        self::assertSame('Szépség', $term->getTitle('hu'));
        self::assertNull($term->getSlug('hu'));
    }

    public function testTheRootIsTheTermWithoutAParentAndCannotBeDeleted(): void
    {
        $root = $this->terms->getOrCreateRoot('tags');
        $term = $this->term('tags', ['hu' => 'Szépség'], $root);

        self::assertTrue($root->isRoot());
        self::assertFalse($root->isDeleteable());
        self::assertSame('tags', (string) $root);
        self::assertFalse($term->isRoot());
        self::assertTrue($term->isDeleteable());
    }

    public function testTheOptionLabelIsIndentedByTheLevel(): void
    {
        $top = $this->term('categories', ['hu' => 'Parfüm']);
        $child = $this->term('categories', ['hu' => 'Női'], $top);
        $grandchild = $this->term('categories', ['hu' => 'Virágos'], $child);

        self::assertSame('Parfüm', $top->getOptionLabel());
        self::assertSame('- Női', $child->getOptionLabel());
        self::assertSame('-- Virágos', $grandchild->getOptionLabel());
    }

    public function testTheTaxonomyIsCopiedToTheTranslationForTheUniqueIndex(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);
        $this->em->clear();

        $found = $this->em->find(Term::class, $term->getId());
        self::assertInstanceOf(Term::class, $found);
        self::assertSame('tags', $found->findTranslation('hu')?->getTaxonomy());
        self::assertSame('tags', $found->findTranslation('en')?->getTaxonomy());
    }

    public function testATranslationWithoutTitleAndSlugIsEmpty(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $translation = $term->findTranslation('hu');
        self::assertNotNull($translation);
        self::assertSame('tags', $translation->getTaxonomy());
        self::assertFalse($translation->isEmpty());

        $translation->setTitle(null)->setSlug(null);

        self::assertTrue($translation->isEmpty(), 'the copied taxonomy does not make it non-empty');
    }

    public function testTheVisibilityFilterHasAnIndexOfTheTaxonomyAndTheOnlineFlag(): void
    {
        $indexes = $this->em->getClassMetadata(Term::class)->table['indexes'] ?? [];

        self::assertSame(['taxonomy', 'online'], $indexes['idx_taxonomy_term_online']['columns'] ?? null);
    }

    public function testThePathIsTheTitlesFromTheTopWithoutTheRoot(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $virag = $this->term('categories', ['hu' => 'Virágos'], $noi);

        self::assertSame('Parfüm', $parfum->getPath());
        self::assertSame('Parfüm › Női › Virágos', $virag->getPath());
        self::assertSame('Parfüm / Női / Virágos', $virag->getPath(' / '));
    }

    public function testATermIsEffectivelyOnlineWhenItAndItsAncestorsAre(): void
    {
        $parent = $this->term('categories', ['hu' => 'Szülő'], null, false);
        $child = $this->term('categories', ['hu' => 'Gyerek'], $parent);
        $other = $this->term('categories', ['hu' => 'Másik']);

        self::assertFalse($parent->isEffectivelyOnline());
        self::assertTrue($child->isOnline());
        self::assertFalse($child->isEffectivelyOnline(), 'below an offline term');
        self::assertTrue($other->isEffectivelyOnline());
    }

    public function testATermMayHaveChildrenWhenTheTaxonomyAllowsAnotherLevel(): void
    {
        $tags = $this->term('tags', ['hu' => 'Szépség']);
        $section = $this->term('sections', ['hu' => 'Blog']);
        $news = $this->term('sections', ['hu' => 'Hírek'], $section);
        $category = $this->term('categories', ['hu' => 'Parfüm']);
        $this->em->clear();

        $load = fn (Term $t): Term => $this->em->find(Term::class, $t->getId()) ?? throw new LogicException('not found');

        self::assertFalse($load($tags)->canHaveChildren(), 'the terms of a flat list have no children');
        self::assertTrue($load($section)->canHaveChildren(), 'level 1 of a two level tree');
        self::assertFalse($load($news)->canHaveChildren(), 'level 2 of a two level tree');
        self::assertTrue($load($category)->canHaveChildren(), 'an unlimited tree');
    }

    public function testTheRootOfAFlatListMayHaveChildrenTheyAreTheTopLevel(): void
    {
        $root = $this->terms->getOrCreateRoot('tags');
        $this->em->clear();

        $loaded = $this->em->find(Term::class, $root->getId());

        self::assertTrue($loaded?->canHaveChildren());
    }

    public function testATermThatDoesNotKnowItsTaxonomyMayHaveChildren(): void
    {
        self::assertTrue(new Term('tags')->canHaveChildren());
    }
}

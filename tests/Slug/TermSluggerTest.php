<?php

namespace Hgabka\TaxonomyBundle\Tests\Slug;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Slug\TermSlugger;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TermSluggerTest extends OrmTestCase
{
    public function testTheSlugOfATitleIsLowerCaseAscii(): void
    {
        self::assertSame('arvizturo-tukorfurogep', $this->slugger->slugify('Árvíztűrő tükörfúrógép', 'hu'));
        self::assertSame('beauty-and-care', $this->slugger->slugify('Beauty & Care', 'en'));
        self::assertSame(TermSlugger::EMPTY, $this->slugger->slugify('???', 'en'), 'nothing is left of it');
    }

    public function testATakenSlugGetsANumber(): void
    {
        $this->term('tags', ['hu' => 'Szépség']);
        $this->term('tags', ['hu' => 'Szépség!']);
        $third = $this->term('tags', ['hu' => 'szépség']);

        self::assertSame('szepseg-3', $third->getSlug('hu'));
        self::assertSame('szepseg-2', $this->terms->findByTaxonomy('tags')[1]->getSlug('hu'));
    }

    public function testTheSameSlugIsFreeInAnotherLanguageAndTaxonomy(): void
    {
        $this->term('tags', ['hu' => 'Parfum', 'en' => 'Parfum']);
        $other = $this->term('tags', ['en' => 'Parfum']);
        $category = $this->term('categories', ['hu' => 'Parfum']);

        self::assertSame('parfum-2', $other->getSlug('en'), 'taken in English of the same taxonomy');
        self::assertSame('parfum', $category->getSlug('hu'), 'free in another taxonomy');
    }

    public function testAnExistingSlugIsNeverChanged(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $term->setTitle('Egészen más', 'hu');

        self::assertSame(0, $this->slugger->fill($term));
        self::assertSame('szepseg', $term->getSlug('hu'), 'the URL stays when the title changes');
    }

    public function testASlugIsMadeOnlyForTheLanguagesWithATitle(): void
    {
        $term = new Term('tags');
        $term->setTitle('Beauty', 'en')->setSlug('kezi', 'hu');

        self::assertSame(1, $this->slugger->fill($term));
        self::assertSame('beauty', $term->getSlug('en'));
        self::assertSame('kezi', $term->getSlug('hu'), 'a slug that an editor gave stays');
        self::assertFalse($term->hasTitle('hu'));
    }

    public function testATermDoesNotCollideWithItself(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);

        self::assertSame('szepseg', $this->slugger->unique('Szépség', 'tags', 'hu', $term));
        self::assertSame('szepseg-2', $this->slugger->unique('Szépség', 'tags', 'hu'));
    }

    public function testAnotherNotFlushedTermIsSeen(): void
    {
        $first = new Term('tags');
        $first->setTitle('Szépség', 'hu')->setParent($this->terms->getOrCreateRoot('tags'));
        $this->slugger->fill($first);
        $this->em->persist($first);

        $second = new Term('tags');
        $second->setTitle('Szépség', 'hu');
        $this->slugger->fill($second);

        self::assertSame('szepseg', $first->getSlug('hu'));
        self::assertSame('szepseg-2', $second->getSlug('hu'), 'the first one is not flushed yet');
    }

    public function testALongTitleIsCutAndTheNumberStillFits(): void
    {
        $long = str_repeat('a', 300);
        $this->term('tags', ['hu' => $long]);

        $slug = $this->slugger->unique($long, 'tags', 'hu');

        self::assertSame(TermSlugger::MAX_LENGTH, strlen($slug));
        self::assertStringEndsWith('-2', $slug);
    }
}

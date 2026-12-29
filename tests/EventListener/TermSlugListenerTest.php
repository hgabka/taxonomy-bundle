<?php

namespace Hgabka\TaxonomyBundle\Tests\EventListener;

use Doctrine\ORM\PersistentCollection;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TermSlugListenerTest extends OrmTestCase
{
    public function testANewTermGetsItsSlugsWhenSaved(): void
    {
        $term = new Term('tags');
        $term->setTitle('Szépség', 'hu')->setTitle('Beauty', 'en')->setParent($this->terms->getOrCreateRoot('tags'));
        $this->em->persist($term);
        $this->em->flush();
        $this->em->clear();

        $found = $this->terms->findOneBySlug('tags', 'szepseg', 'hu');
        self::assertNotNull($found);
        self::assertSame('beauty', $found->getSlug('en'));
    }

    public function testASlugGivenByAnEditorStays(): void
    {
        $term = new Term('tags');
        $term->setTitle('Szépség', 'hu')->setSlug('kulonleges', 'hu')->setParent($this->terms->getOrCreateRoot('tags'));
        $this->em->persist($term);
        $this->em->flush();

        self::assertSame('kulonleges', $term->getSlug('hu'));
    }

    public function testTwoNewTermsWithTheSameTitleInOneFlushGetDifferentSlugs(): void
    {
        $root = $this->terms->getOrCreateRoot('tags');
        $first = new Term('tags');
        $second = new Term('tags');
        $this->em->persist($first);
        $this->em->persist($second);
        // the titles come after the persist: the translations are not scheduled yet when the listener runs
        $first->setTitle('Szépség', 'hu')->setParent($root);
        $second->setTitle('Szépség', 'hu')->setParent($root);
        $this->em->flush();

        self::assertSame('szepseg', $first->getSlug('hu'));
        self::assertSame('szepseg-2', $second->getSlug('hu'));
    }

    public function testANewLanguageOfALoadedTermGetsASlug(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $this->em->clear();

        $loaded = $this->em->find(Term::class, $term->getId());
        self::assertInstanceOf(Term::class, $loaded);
        $loaded->setTitle('Beauty', 'en');
        $this->em->flush();
        $this->em->clear();

        $found = $this->em->find(Term::class, $term->getId());
        self::assertInstanceOf(Term::class, $found);
        self::assertSame('beauty', $found->getSlug('en'));
        self::assertSame('szepseg', $found->getSlug('hu'), 'the slug of the other language is as it was');
    }

    public function testAChangedTitleKeepsTheSlug(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $term->setTitle('Valami más', 'hu');
        $this->em->flush();

        self::assertSame('szepseg', $term->getSlug('hu'));
    }

    public function testALoadedTermWhoseTranslationsWereNotReadCostsNoQuery(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $this->em->clear();

        $loaded = $this->em->find(Term::class, $term->getId());
        self::assertInstanceOf(Term::class, $loaded);
        $loaded->setOnline(false);
        $this->em->flush();

        $translations = $loaded->getTranslations();
        self::assertInstanceOf(PersistentCollection::class, $translations);
        self::assertFalse($translations->isInitialized(), 'the flush did not load the translations');
    }

    public function testClearingATitleKeepsTheSlugButTheTermIsGoneFromTheLanguage(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $term->setTitle(null, 'hu');
        $this->em->flush();
        $this->em->clear();

        self::assertNull($this->terms->findOneBySlug('tags', 'szepseg', 'hu'), 'without a title the term does not exist in the language');
        self::assertSame([], $this->terms->findByTaxonomy('tags', 'hu'));
    }
}

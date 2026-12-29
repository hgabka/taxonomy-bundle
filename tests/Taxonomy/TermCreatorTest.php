<?php

namespace Hgabka\TaxonomyBundle\Tests\Taxonomy;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * @coversNothing
 */
class TermCreatorTest extends OrmTestCase
{
    public function testANewTitleMakesATermUnderTheRootThatIsNotFlushed(): void
    {
        $terms = $this->creator->resolve('tags', ['Szépség']);

        self::assertCount(1, $terms);
        self::assertSame('Szépség', $terms[0]->getTitle('hu'));
        self::assertNull($terms[0]->getId(), 'persisted, not flushed: it is saved with the entity that has it');
        self::assertTrue($terms[0]->getParent()?->isRoot(), 'under the root of the taxonomy');
        self::assertNotNull($this->terms->findRoot('tags'), 'the root was made for it');
        self::assertCount(0, $this->terms->findByTaxonomy('tags', null, false), 'nothing was saved');
    }

    public function testASavedNewTermGetsItsSlug(): void
    {
        $terms = $this->creator->resolve('tags', ['Szépség és ápolás']);
        $this->em->flush();

        self::assertSame('szepseg-es-apolas', $terms[0]->getSlug('hu'));
        self::assertNotNull($terms[0]->getId());
    }

    public function testATermThatIsThereIsFoundWhateverTheCaseAndTheAccents(): void
    {
        $existing = $this->term('tags', ['hu' => 'Szépség']);

        $terms = $this->creator->resolve('tags', ['szepseg', 'SZÉPSÉG']);

        self::assertSame([$existing], $terms, 'one term, the same');
        $this->em->flush();
        self::assertCount(1, $this->terms->findByTaxonomy('tags', null, false), 'no copy was made');
    }

    public function testATermOfAnotherLanguageOfTheTitleIsFoundToo(): void
    {
        $existing = $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);

        self::assertSame([$existing], $this->creator->resolve('tags', ['Beauty']));
    }

    public function testAnOfflineTermIsFoundToo(): void
    {
        $offline = $this->term('tags', ['hu' => 'Rejtett'], null, false);

        self::assertSame([$offline], $this->creator->resolve('tags', ['Rejtett']));
    }

    public function testTheSameNewTitleTwiceMakesOneTerm(): void
    {
        $terms = $this->creator->resolve('tags', ['Haj', 'haj', ' Haj ']);

        self::assertCount(1, $terms);
    }

    public function testTheOrderOfTheTitlesIsKept(): void
    {
        $a = $this->term('tags', ['hu' => 'Alma']);
        $terms = $this->creator->resolve('tags', ['Körte', 'Alma', 'Dió']);

        self::assertSame(['Körte', 'Alma', 'Dió'], array_map(static fn (Term $t): ?string => $t->getTitle('hu'), $terms));
        self::assertSame($a, $terms[1]);
    }

    public function testWhatIsNoTitleIsLeftOut(): void
    {
        $terms = $this->creator->resolve('tags', ['', '   ', '???', str_repeat('a', 256), 'Jó']);

        self::assertSame(['Jó'], array_map(static fn (Term $t): ?string => $t->getTitle('hu'), $terms));
        self::assertTrue($this->creator->isTitle('Jó'));
        self::assertFalse($this->creator->isTitle('!!!'));
        self::assertTrue($this->creator->isTitle(str_repeat('a', 255)));
        self::assertFalse($this->creator->isTitle(str_repeat('a', 256)));
    }

    public function testTheTitleIsInTheLanguageOfTheRequest(): void
    {
        $english = new Request();
        $english->setLocale('en');
        $this->requests->push($english);

        $terms = $this->creator->resolve('tags', ['Beauty']);

        self::assertSame('en', $this->creator->locale());
        self::assertSame('Beauty', $terms[0]->getTitle('en'));
        self::assertNull($terms[0]->getTitle('hu'), 'a term exists in the language it has a title in');
    }

    public function testALanguageTheProjectDoesNotHaveIsTheFirstLanguageOfTheProject(): void
    {
        $german = new Request();
        $german->setLocale('de');
        $this->requests->push($german);

        self::assertSame('hu', $this->creator->locale());
    }
}

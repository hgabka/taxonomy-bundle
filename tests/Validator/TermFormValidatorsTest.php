<?php

namespace Hgabka\TaxonomyBundle\Tests\Validator;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Tests\Support\BundleValidatorFactory;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * What the form of a term is asked for: a title in some language, a slug that is right and free.
 *
 * @coversNothing
 */
class TermFormValidatorsTest extends OrmTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = BundleValidatorFactory::validator($this->terms, $this->taxonomies);
    }

    public function testATermWithATitleInOneLanguageIsFine(): void
    {
        $term = $this->newTerm()->setTitle('Beauty', 'en');

        self::assertCount(0, $this->validator->validate($term));
    }

    public function testATermWithoutATitleIsNot(): void
    {
        $term = $this->newTerm();
        $term->setTitle('  ', 'hu')->setTitle(null, 'en');

        $violations = $this->validator->validate($term);

        self::assertCount(1, $violations);
        self::assertSame('translations', $violations[0]->getPropertyPath());
        self::assertSame('hg_taxonomy.validation.title_required', $violations[0]->getMessageTemplate());
    }

    public function testTheHiddenRootNeedsNoTitle(): void
    {
        self::assertCount(0, $this->validator->validate($this->terms->getOrCreateRoot('tags')));
    }

    public function testAFreeSlugIsFine(): void
    {
        $term = $this->newTerm()->setTitle('Szépség', 'hu')->setSlug('szepseg-apolas', 'hu');

        self::assertCount(0, $this->validator->validate($term));
    }

    public function testATakenSlugIsReportedOnTheSlugOfThatLanguage(): void
    {
        $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);
        $term = $this->newTerm()->setTitle('Más', 'hu')->setSlug('szepseg', 'hu')->setTitle('Other', 'en')->setSlug('other', 'en');

        $violations = $this->validator->validate($term);

        self::assertCount(1, $violations);
        self::assertSame('translations[hu].slug', $violations[0]->getPropertyPath());
        self::assertSame('hg_taxonomy.validation.slug_taken', $violations[0]->getMessageTemplate());
        self::assertSame('szepseg', $violations[0]->getParameters()['{{ slug }}']);
    }

    public function testTheSameSlugIsFreeInAnotherLanguageAndTaxonomy(): void
    {
        $this->term('tags', ['hu' => 'Szépség']);
        $term = $this->newTerm()->setTitle('Beauty', 'en')->setSlug('szepseg', 'en');
        $other = $this->newTerm('categories')->setTitle('Szépség', 'hu')->setSlug('szepseg', 'hu');

        self::assertCount(0, $this->validator->validate($term));
        self::assertCount(0, $this->validator->validate($other));
    }

    public function testATermKeepsItsOwnSlug(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $this->em->refresh($term);

        self::assertCount(0, $this->validator->validate($term));
    }

    public function testASlugOfTheWrongFormIsReported(): void
    {
        $term = $this->newTerm()->setTitle('Szépség', 'hu')->setSlug('Szép ség', 'hu');

        $violations = $this->validator->validate($term);

        self::assertCount(1, $violations);
        self::assertSame('translations[hu].slug', $violations[0]->getPropertyPath());
        self::assertSame('hg_taxonomy.validation.slug_format', $violations[0]->getMessageTemplate());
    }

    public function testAnEmptySlugIsLeftToTheListenerThatMakesIt(): void
    {
        $term = $this->newTerm()->setTitle('Szépség', 'hu');

        self::assertCount(0, $this->validator->validate($term));
    }

    private function newTerm(string $taxonomy = 'tags'): Term
    {
        return new Term($taxonomy)->setParent($this->terms->getOrCreateRoot($taxonomy));
    }
}

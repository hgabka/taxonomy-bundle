<?php

namespace Hgabka\TaxonomyBundle\Tests\Validator;

use Doctrine\Common\Collections\ArrayCollection;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermFieldValidator;
use InvalidArgumentException;
use stdClass;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<TermFieldValidator>
 *
 * @coversNothing
 */
class TermFieldValidatorTest extends ConstraintValidatorTestCase
{
    public function testNothingIsValid(): void
    {
        $this->validator->validate(null, new TermField('tags'));
        $this->validator->validate(new ArrayCollection(), new TermField('tags', max: 1));

        $this->assertNoViolation();
    }

    public function testATermOfTheTaxonomyIsValid(): void
    {
        $this->validator->validate($this->term('tags'), new TermField('tags'));

        $this->assertNoViolation();
    }

    public function testManyTermsOfTheTaxonomyAreValid(): void
    {
        $this->validator->validate(new ArrayCollection([$this->term('tags'), $this->term('tags', 'Haj')]), new TermField('tags'));
        $this->validator->validate([$this->term('tags'), $this->term('tags', 'Haj')], new TermField('tags', max: 2));

        $this->assertNoViolation();
    }

    public function testATermOfAnotherTaxonomyIsNot(): void
    {
        $term = $this->term('categories', 'Parfüm');

        $this->validator->validate($term, new TermField('tags'));

        $this->buildViolation('hg_taxonomy.validation.wrong_taxonomy')
            ->setParameter('{{ term }}', 'Parfüm')
            ->setParameter('{{ taxonomy }}', 'tags')
            ->setInvalidValue($term)
            ->assertRaised()
        ;
    }

    public function testEveryTermOfAnotherTaxonomyIsReported(): void
    {
        $first = $this->term('categories', 'A');
        $second = $this->term('categories', 'B');

        $this->validator->validate([$first, $this->term('tags'), $second], new TermField('tags'));

        $this->buildViolation('hg_taxonomy.validation.wrong_taxonomy')
            ->setParameter('{{ term }}', 'A')
            ->setParameter('{{ taxonomy }}', 'tags')
            ->setInvalidValue($first)
            ->buildNextViolation('hg_taxonomy.validation.wrong_taxonomy')
            ->setParameter('{{ term }}', 'B')
            ->setParameter('{{ taxonomy }}', 'tags')
            ->setInvalidValue($second)
            ->assertRaised()
        ;
    }

    public function testTheHiddenRootIsNotATerm(): void
    {
        $root = new Term('tags');

        $this->validator->validate($root, new TermField('tags'));

        $this->buildViolation('hg_taxonomy.validation.root')
            ->setParameter('{{ term }}', 'tags')
            ->setParameter('{{ taxonomy }}', 'tags')
            ->setInvalidValue($root)
            ->assertRaised()
        ;
    }

    public function testMoreTermsThanTheLimitAreNotValid(): void
    {
        $terms = new ArrayCollection([$this->term('tags', 'A'), $this->term('tags', 'B'), $this->term('tags', 'C')]);

        $this->validator->validate($terms, new TermField('tags', max: 2));

        $this->buildViolation('hg_taxonomy.validation.too_many')
            ->setParameter('{{ limit }}', '2')
            ->setParameter('{{ taxonomy }}', 'tags')
            ->setInvalidValue($terms)
            ->assertRaised()
        ;
    }

    public function testATermWithChildrenIsNotValidWhenOnlyLeavesAreAllowed(): void
    {
        $parent = $this->term('categories', 'Parfüm', false);

        $this->validator->validate($parent, new TermField('categories', onlyLeaves: true));

        $this->buildViolation('hg_taxonomy.validation.not_leaf')
            ->setParameter('{{ term }}', 'Parfüm')
            ->setParameter('{{ taxonomy }}', 'categories')
            ->setInvalidValue($parent)
            ->assertRaised()
        ;
    }

    public function testATermWithChildrenIsValidByDefault(): void
    {
        $this->validator->validate($this->term('categories', 'Parfüm', false), new TermField('categories'));

        $this->assertNoViolation();
    }

    public function testALeafAndATermNotSavedYetAreValidWhenOnlyLeavesAreAllowed(): void
    {
        $unsaved = new Term('categories');
        $unsaved->setTitle('Új', 'hu')->setParent(new Term('categories'));

        $this->validator->validate([$this->term('categories'), $unsaved], new TermField('categories', onlyLeaves: true));

        $this->assertNoViolation();
    }

    public function testSomethingThatIsNotATermIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(new stdClass(), new TermField('tags'));
    }

    public function testACollectionOfThingsThatAreNotTermsIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate([new stdClass()], new TermField('tags'));
    }

    public function testAnotherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate($this->term('tags'), new NotBlank());
    }

    public function testALimitBelowOneIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TermField('tags', max: 0);
    }

    protected function createValidator(): TermFieldValidator
    {
        return new TermFieldValidator();
    }

    private function term(string $taxonomy, string $title = 'Szépség', bool $leaf = true): Term
    {
        $term = new Term($taxonomy);
        $term->setTitle($title, 'hu')->setParent(new Term($taxonomy));
        $term->setLeft(2)->setRight($leaf ? 3 : 5);

        return $term;
    }
}

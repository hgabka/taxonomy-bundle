<?php

namespace Hgabka\TaxonomyBundle\Tests\Validator;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Taxonomy\TermDepthRule;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermDepthValidator;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidatorFactoryInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The constraint on the Term itself, as the validator of a project runs it (the attribute of the entity).
 */
class TermDepthValidatorTest extends OrmTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $rule = new TermDepthRule($this->taxonomies, $this->terms);
        $this->validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new class($rule) implements ConstraintValidatorFactoryInterface {
                public function __construct(private readonly TermDepthRule $rule)
                {
                }

                public function getInstance(Constraint $constraint): ConstraintValidatorInterface
                {
                    $class = $constraint->validatedBy();

                    return TermDepthValidator::class === $class ? new TermDepthValidator($this->rule) : new $class();
                }
            })
            ->getValidator()
        ;
    }

    public function testANewTermUnderATopTermOfATwoLevelTreeIsValid(): void
    {
        $top = $this->term('sections', ['hu' => 'Blog']);
        $this->em->refresh($top);
        $new = new Term('sections');
        $new->setTitle('Hírek', 'hu')->setParent($top);

        self::assertCount(0, $this->validator->validate($new));
    }

    public function testANewTermTooDeepIsInvalidAtTheParent(): void
    {
        $top = $this->term('sections', ['hu' => 'Blog']);
        $child = $this->term('sections', ['hu' => 'Hírek'], $top);
        $this->em->refresh($child);
        $new = new Term('sections');
        $new->setTitle('Régi hírek', 'hu')->setParent($child);

        $violations = $this->validator->validate($new);

        self::assertCount(1, $violations);
        self::assertSame('parent', $violations[0]->getPropertyPath());
        self::assertSame(TermDepthRule::TOO_DEEP, $violations[0]->getMessageTemplate());
        self::assertSame('2', $violations[0]->getParameters()['{{ max }}']);
    }

    public function testTheHiddenRootIsNotInAPlace(): void
    {
        self::assertCount(0, $this->validator->validate($this->terms->getOrCreateRoot('sections')));
    }

    public function testATermIsNotValidUnderItsOwnDescendant(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->em->refresh($parfum);
        $this->em->refresh($noi);
        $parfum->setParent($noi);

        $violations = $this->validator->validate($parfum);

        self::assertCount(1, $violations);
        self::assertSame(TermDepthRule::INTO_ITSELF, $violations[0]->getMessageTemplate());
    }
}

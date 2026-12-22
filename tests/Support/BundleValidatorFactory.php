<?php

namespace Hgabka\TaxonomyBundle\Tests\Support;

use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TermDepthRule;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermDepthValidator;
use Hgabka\TaxonomyBundle\Validator\Constraint\UniqueTermSlugValidator;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidatorFactoryInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The validators of the bundle with what the container gives them in a project, the others as they are.
 */
final readonly class BundleValidatorFactory implements ConstraintValidatorFactoryInterface
{
    public function __construct(
        private TermRepository $terms,
        private TaxonomyRegistry $taxonomies,
    ) {
    }

    public static function validator(TermRepository $terms, TaxonomyRegistry $taxonomies): ValidatorInterface
    {
        return Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new self($terms, $taxonomies))
            ->getValidator()
        ;
    }

    public function getInstance(Constraint $constraint): ConstraintValidatorInterface
    {
        $class = $constraint->validatedBy();

        return match ($class) {
            TermDepthValidator::class => new TermDepthValidator(new TermDepthRule($this->taxonomies, $this->terms)),
            UniqueTermSlugValidator::class => new UniqueTermSlugValidator($this->terms),
            default => new $class(),
        };
    }
}

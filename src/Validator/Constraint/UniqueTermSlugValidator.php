<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermTranslation;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class UniqueTermSlugValidator extends ConstraintValidator
{
    public function __construct(private readonly TermRepository $terms)
    {
    }

    /**
     * @throws UnexpectedTypeException
     * @throws UnexpectedValueException
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueTermSlug) {
            throw new UnexpectedTypeException($constraint, UniqueTermSlug::class);
        }

        if (null === $value) {
            return;
        }

        if (!$value instanceof TermTranslation) {
            throw new UnexpectedValueException($value, TermTranslation::class);
        }

        $slug = $value->getSlug();
        $term = $value->getTranslatable();
        if (null === $slug || !$term instanceof Term || null === $value->getLocale()) {
            return;
        }

        if (1 !== preg_match(UniqueTermSlug::FORMAT, $slug)) {
            $this->context->buildViolation($constraint->formatMessage)->atPath('slug')->addViolation();

            return;
        }

        if ($this->terms->isSlugTaken($term->getTaxonomy(), $value->getLocale(), $slug, $term)) {
            $this->context->buildViolation($constraint->takenMessage)->setParameter('{{ slug }}', $slug)->atPath('slug')->addViolation();
        }
    }
}

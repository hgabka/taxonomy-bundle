<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Taxonomy\TermDepthRule;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class TermDepthValidator extends ConstraintValidator
{
    public function __construct(private readonly TermDepthRule $rule)
    {
    }

    /**
     * @throws UnexpectedTypeException
     * @throws UnexpectedValueException
     * @throws UnknownTaxonomyException
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TermDepth) {
            throw new UnexpectedTypeException($constraint, TermDepth::class);
        }

        if (null === $value) {
            return;
        }

        if (!$value instanceof Term) {
            throw new UnexpectedValueException($value, Term::class);
        }

        // the hidden root has no parent: it is not in a place
        $parent = $value->getParent();
        if (null === $parent) {
            return;
        }

        $violation = $this->rule->violation($value, $parent);
        if (null !== $violation) {
            $this->context->buildViolation($violation['message'])
                ->setParameters($violation['parameters'])
                ->atPath('parent')
                ->addViolation()
            ;
        }
    }
}

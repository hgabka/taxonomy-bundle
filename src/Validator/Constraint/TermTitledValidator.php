<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Hgabka\TaxonomyBundle\Entity\Term;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class TermTitledValidator extends ConstraintValidator
{
    /**
     * @throws UnexpectedTypeException
     * @throws UnexpectedValueException
     */
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TermTitled) {
            throw new UnexpectedTypeException($constraint, TermTitled::class);
        }

        if (null === $value) {
            return;
        }

        if (!$value instanceof Term) {
            throw new UnexpectedValueException($value, Term::class);
        }

        // the hidden root stands for its taxonomy, it has no title
        if ($value->isRoot() && null !== $value->getId()) {
            return;
        }

        if ([] === $value->getLocales()) {
            $this->context->buildViolation($constraint->message)->atPath('translations')->addViolation();
        }
    }
}

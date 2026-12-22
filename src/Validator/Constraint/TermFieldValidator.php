<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Hgabka\TaxonomyBundle\Entity\Term;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

use function is_iterable;

class TermFieldValidator extends ConstraintValidator
{
    /**
     * @throws UnexpectedTypeException
     * @throws UnexpectedValueException
     */
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TermField) {
            throw new UnexpectedTypeException($constraint, TermField::class);
        }

        if (null === $value) {
            return;
        }

        $terms = [];
        if ($value instanceof Term) {
            $terms[] = $value;
        } elseif (is_iterable($value)) {
            foreach ($value as $term) {
                if (!$term instanceof Term) {
                    throw new UnexpectedValueException($term, Term::class);
                }
                $terms[] = $term;
            }
        } else {
            throw new UnexpectedValueException($value, Term::class . '|iterable<' . Term::class . '>');
        }

        if (null !== $constraint->max && count($terms) > $constraint->max) {
            $this->context->buildViolation($constraint->tooManyMessage)
                ->setParameter('{{ limit }}', (string) $constraint->max)
                ->setParameter('{{ taxonomy }}', $constraint->taxonomy)
                ->setInvalidValue($value)
                ->addViolation()
            ;
        }

        foreach ($terms as $term) {
            $this->validateTerm($term, $constraint);
        }
    }

    private function validateTerm(Term $term, TermField $constraint): void
    {
        $parameters = ['{{ term }}' => (string) $term, '{{ taxonomy }}' => $constraint->taxonomy];

        if ($term->isRoot()) {
            $this->context->buildViolation($constraint->rootMessage)->setParameters($parameters)->setInvalidValue($term)->addViolation();

            return;
        }

        if ($term->getTaxonomy() !== $constraint->taxonomy) {
            $this->context->buildViolation($constraint->wrongTaxonomyMessage)->setParameters($parameters)->setInvalidValue($term)->addViolation();

            return;
        }

        // a leaf has no room between its left and right numbers; a term that is not saved yet has no children
        if ($constraint->onlyLeaves && null !== $term->getLeft() && null !== $term->getRight() && $term->getRight() - $term->getLeft() > 1) {
            $this->context->buildViolation($constraint->notLeafMessage)->setParameters($parameters)->setInvalidValue($term)->addViolation();
        }
    }
}

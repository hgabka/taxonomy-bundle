<?php

namespace Hgabka\TaxonomyBundle\Form\Type;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use InvalidArgumentException;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Chooses the parent of a term: a term of the same taxonomy (or the root of the tree, the top level), but not the term
 * itself or one of its descendants, and not one that would put the term (with its descendants) deeper than the
 * max_depth of the taxonomy allows.
 */
class TermParentType extends AbstractType
{
    public function __construct(
        private readonly TaxonomyRegistry $taxonomies,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Term::class,
            'required' => true,
            'query_builder' => fn (Options $options): callable => fn (EntityRepository $repository) => $this->queryBuilder($repository, $options['term']),
            'choice_label' => fn (Term $term): string => $this->label($term),
            'choice_translation_domain' => false,
        ]);

        $resolver->setRequired('term');
        $resolver->setAllowedTypes('term', Term::class);
    }

    public function getParent(): string
    {
        return EntityType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'hg_term_parent';
    }

    /**
     * The root is the first line, "the top level", and the terms are below it: a term is indented by its level, so a
     * top level term is one step in from the root.
     *
     * @throws InvalidArgumentException
     */
    private function label(Term $term): string
    {
        if ($term->isRoot()) {
            return $this->translator->trans('hg_taxonomy.label.top_level', [], 'messages');
        }

        return str_repeat('-', max(1, $term->getLevel() ?? 1)) . ' ' . ($term->getAnyTitle() ?? '#' . ($term->getId() ?? '?'));
    }

    /**
     * @param EntityRepository<Term> $repository
     *
     * @throws UnknownTaxonomyException
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    private function queryBuilder(EntityRepository $repository, Term $term): QueryBuilder
    {
        $qb = $repository->createQueryBuilder('t')
            ->where('t.taxonomy = :taxonomy')
            ->setParameter('taxonomy', $term->getTaxonomy())
            ->orderBy('t.lft', 'ASC')
        ;

        // not the term and its descendants (a saved term only: a new one has no descendants)
        if (null !== $term->getId() && null !== $term->getLeft() && null !== $term->getRight()) {
            $qb->andWhere('NOT (t.lft >= :lft AND t.rgt <= :rgt)')
                ->setParameter('lft', $term->getLeft())
                ->setParameter('rgt', $term->getRight())
            ;
        }

        // the term is on the level below its parent, and its descendants keep their distance from it
        $max = $this->taxonomies->has($term->getTaxonomy()) ? $this->taxonomies->get($term->getTaxonomy())->getMaxDepth() : null;
        if (null !== $max) {
            $height = $repository instanceof TermRepository ? $repository->getSubtreeHeight($term) : 0;
            $qb->andWhere('t.lvl <= :deepest')->setParameter('deepest', max(0, $max - 1 - $height));
        }

        return $qb;
    }
}

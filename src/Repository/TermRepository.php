<?php

namespace Hgabka\TaxonomyBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepositoryInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Doctrine\ORM\QueryBuilder;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermTranslation;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\UtilsBundle\Entity\NestedTreeEntityInterface;
use Hgabka\UtilsBundle\Repository\NestedTreeRepository;

use function sprintf;

/**
 * The terms. The terms of a taxonomy are a tree of their own, under a hidden root term (see getRoot); the queries of
 * the site go through onlyVisible(), so an offline term (and everything below it) is as if it was not there.
 *
 * @extends NestedTreeRepository<Term>
 */
class TermRepository extends NestedTreeRepository implements ServiceEntityRepositoryInterface
{
    public function __construct(EntityManagerInterface $manager, private readonly TaxonomyRegistry $taxonomies)
    {
        parent::__construct($manager, $manager->getClassMetadata(Term::class));
    }

    /**
     * The hidden root of the tree of a taxonomy, null if there is none yet (reading never creates it: no root is an
     * empty tree). Should there be more than one by accident, the oldest.
     *
     * @throws NonUniqueResultException
     */
    public function findRoot(string $taxonomy): ?Term
    {
        $root = $this->createQueryBuilder('t')
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('t.parent IS NULL')
            ->setParameter('taxonomy', $taxonomy)
            ->orderBy('t.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;

        return $root instanceof Term ? $root : null;
    }

    /**
     * The hidden root of the tree of a taxonomy, made (and the entity manager flushed, the tree needs it) if it is not
     * there yet. Only for the taxonomies of the configuration.
     *
     * @throws UnknownTaxonomyException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function getOrCreateRoot(string $taxonomy): Term
    {
        $root = $this->findRoot($taxonomy);
        if (null !== $root) {
            return $root;
        }

        if (!$this->taxonomies->has($taxonomy)) {
            throw UnknownTaxonomyException::forCode($taxonomy, $this->taxonomies->codes());
        }

        $root = new Term($taxonomy);
        $this->getEntityManager()->persist($root);
        $this->getEntityManager()->flush();

        return $root;
    }

    /**
     * Only the terms that are there for the site: online, with no offline ancestor (the hidden root is online).
     */
    public function onlyVisible(QueryBuilder $qb, string $alias = 't'): QueryBuilder
    {
        $ancestor = 'anc_' . $alias;

        return $qb
            ->andWhere($alias . '.online = true')
            ->andWhere(sprintf(
                'NOT EXISTS (SELECT %1$s.id FROM %2$s %1$s WHERE %1$s.taxonomy = %3$s.taxonomy AND %1$s.lft < %3$s.lft AND %1$s.rgt > %3$s.rgt AND %1$s.online = false)',
                $ancestor,
                Term::class,
                $alias,
            ))
        ;
    }

    /**
     * Only the terms that exist in the language: the ones with a title in it.
     */
    public function onlyInLocale(QueryBuilder $qb, string $locale, string $alias = 't'): QueryBuilder
    {
        $translation = 'loc_' . $alias;

        return $qb
            ->innerJoin($alias . '.translations', $translation, 'WITH', sprintf("%1\$s.locale = :locale_%2\$s AND %1\$s.title IS NOT NULL AND %1\$s.title <> ''", $translation, $alias))
            ->setParameter('locale_' . $alias, $locale)
        ;
    }

    /**
     * The terms of a taxonomy in the order of the tree (a level shows how deep a term is), without the hidden root.
     * With a language only the terms that exist in it. By default only the visible ones, the admin asks for all.
     *
     * @return list<Term>
     */
    public function findByTaxonomy(string $taxonomy, ?string $locale = null, bool $onlyVisible = true): array
    {
        $qb = $this->createQueryBuilder('t')
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('t.parent IS NOT NULL')
            ->setParameter('taxonomy', $taxonomy)
            ->orderBy('t.lft', 'ASC')
        ;
        if (null !== $locale) {
            $this->onlyInLocale($qb, $locale);
        }
        if ($onlyVisible) {
            $this->onlyVisible($qb);
        }

        /** @var list<Term> $terms */
        $terms = $qb->getQuery()->getResult();

        return $terms;
    }

    /**
     * The tree of a taxonomy as a list in the order of the tree: see findByTaxonomy().
     *
     * @return list<Term>
     */
    public function getTree(string $taxonomy, ?string $locale = null, bool $onlyVisible = true): array
    {
        return $this->findByTaxonomy($taxonomy, $locale, $onlyVisible);
    }

    /**
     * The term of a slug in a language.
     *
     * @throws NonUniqueResultException
     */
    public function findOneBySlug(string $taxonomy, string $slug, string $locale, bool $onlyVisible = true): ?Term
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.translations', 'tr', 'WITH', "tr.locale = :locale AND tr.slug = :slug AND tr.title IS NOT NULL AND tr.title <> ''")
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('t.parent IS NOT NULL')
            ->setParameter('taxonomy', $taxonomy)
            ->setParameter('locale', $locale)
            ->setParameter('slug', $slug)
            ->setMaxResults(1)
        ;
        if ($onlyVisible) {
            $this->onlyVisible($qb);
        }

        $term = $qb->getQuery()->getOneOrNullResult();

        return $term instanceof Term ? $term : null;
    }

    /**
     * The term of a slug in any language (the first one, when the slug is of terms of different languages).
     *
     * @throws NonUniqueResultException
     */
    public function findOneBySlugInAnyLocale(string $taxonomy, string $slug, bool $onlyVisible = true): ?Term
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.translations', 'tr', 'WITH', "tr.slug = :slug AND tr.title IS NOT NULL AND tr.title <> ''")
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('t.parent IS NOT NULL')
            ->setParameter('taxonomy', $taxonomy)
            ->setParameter('slug', $slug)
            ->orderBy('t.id', 'ASC')
            ->setMaxResults(1)
        ;
        if ($onlyVisible) {
            $this->onlyVisible($qb);
        }

        $term = $qb->getQuery()->getOneOrNullResult();

        return $term instanceof Term ? $term : null;
    }

    /**
     * The ids of the descendants of a term (and the term itself), in the order of the tree. By default only the
     * visible ones, so what is below an offline term is not in the list.
     *
     * @return list<int>
     */
    public function getSubtreeIds(Term $term, bool $includeSelf = true, bool $onlyVisible = true): array
    {
        if (null === $term->getLeft() || null === $term->getRight()) {
            return [];
        }

        $qb = $this->createQueryBuilder('t')
            ->select('t.id')
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('t.lft >= :lft')
            ->andWhere('t.rgt <= :rgt')
            ->setParameter('taxonomy', $term->getTaxonomy())
            ->setParameter('lft', $term->getLeft())
            ->setParameter('rgt', $term->getRight())
            ->orderBy('t.lft', 'ASC')
        ;
        if (!$includeSelf) {
            $qb->andWhere('t.id <> :self')->setParameter('self', $term->getId());
        }
        if ($onlyVisible) {
            $this->onlyVisible($qb);
        }

        /** @var list<array{id: int}> $rows */
        $rows = $qb->getQuery()->getArrayResult();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * The ancestors of a term, the top one first, without the hidden root.
     *
     * @return list<Term>
     */
    public function getAncestors(Term $term): array
    {
        if (null === $term->getLeft() || null === $term->getRight()) {
            return [];
        }

        /** @var list<Term> $ancestors */
        $ancestors = $this->createQueryBuilder('t')
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('t.lft < :lft')
            ->andWhere('t.rgt > :rgt')
            ->andWhere('t.parent IS NOT NULL')
            ->setParameter('taxonomy', $term->getTaxonomy())
            ->setParameter('lft', $term->getLeft())
            ->setParameter('rgt', $term->getRight())
            ->orderBy('t.lft', 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $ancestors;
    }

    /**
     * How many levels the descendants of a term go below it: 0 for a term without children, and for one that is not
     * saved yet.
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getSubtreeHeight(Term $term): int
    {
        if (null === $term->getLeft() || null === $term->getRight() || null === $term->getLevel()) {
            return 0;
        }

        $deepest = $this->createQueryBuilder('t')
            ->select('MAX(t.lvl)')
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('t.lft >= :lft')
            ->andWhere('t.rgt <= :rgt')
            ->setParameter('taxonomy', $term->getTaxonomy())
            ->setParameter('lft', $term->getLeft())
            ->setParameter('rgt', $term->getRight())
            ->getQuery()
            ->getSingleScalarResult()
        ;

        return max(0, (int) $deepest - $term->getLevel());
    }

    /**
     * The tree for the admin: the nodes (arrays, as the utils bundle gives them) get the titles of the term in all the
     * languages it has one in ("titles": locale => title) and "hidden": the term is offline, or below an offline one.
     * The titles come in one query for the whole tree.
     *
     * @return array<mixed>|string
     */
    public function getHierarchy(?NestedTreeEntityInterface $root = null, bool $includeNode = false): array|string
    {
        $tree = parent::getHierarchy($root, $includeNode);
        if (!is_array($tree)) {
            return $tree;
        }

        $titles = $this->titlesOf($this->idsOf($tree));

        return $this->decorate($tree, $titles, false);
    }

    /**
     * Lifts the children of a term into its place: under the parent of the term (the nested tree listener puts a moved
     * node among the first children of its new parent, the editor can put them in the order they want).
     * What is deleted with a term would be its whole subtree (the key of the parent column cascades), so a term that is
     * deleted gets its children out first. The tree is moved by the entities, the way the nested tree listener has
     * it, and the term is read again for the numbers it has now.
     *
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     */
    public function liftChildren(Term $term): void
    {
        $parent = $term->getParent();
        if (null === $parent || $term->getChildren()->isEmpty()) {
            return;
        }

        $em = $this->getEntityManager();
        foreach ($term->getChildren()->toArray() as $child) {
            $child->setParent($parent);
        }
        $em->flush();
        // the numbers of the tree changed: the term has to know its new ones before it is removed
        $em->refresh($term);
    }

    /**
     * Deletes a term, its children go up to the place of the term (the terms of a subtree are not lost with it).
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ORMInvalidArgumentException
     */
    public function delete(NestedTreeEntityInterface $object): void
    {
        if ($object instanceof Term) {
            $this->liftChildren($object);
        }

        $em = $this->getEntityManager();
        $em->remove($object);
        $em->flush();
    }

    /**
     * Is the slug taken in the taxonomy and the language (by another term than the given one)?
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function isSlugTaken(string $taxonomy, string $locale, string $slug, ?Term $except = null): bool
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(tr.id)')
            ->from(TermTranslation::class, 'tr')
            ->innerJoin('tr.translatable', 't')
            ->where('t.taxonomy = :taxonomy')
            ->andWhere('tr.locale = :locale')
            ->andWhere('tr.slug = :slug')
            ->setParameter('taxonomy', $taxonomy)
            ->setParameter('locale', $locale)
            ->setParameter('slug', $slug)
        ;
        if (null !== $except?->getId()) {
            $qb->andWhere('t.id <> :except')->setParameter('except', $except->getId());
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * @param array<mixed> $nodes
     *
     * @return list<int>
     */
    private function idsOf(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            if (is_array($node)) {
                if (isset($node['id'])) {
                    $ids[] = (int) $node['id'];
                }
                $ids = [...$ids, ...$this->idsOf(is_array($node['__children'] ?? null) ? $node['__children'] : [])];
            }
        }

        return $ids;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, string>> the term id => locale => title
     */
    private function titlesOf(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<array{id: int|string, locale: string, title: string}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(tr.translatable) AS id', 'tr.locale AS locale', 'tr.title AS title')
            ->from(TermTranslation::class, 'tr')
            ->where('IDENTITY(tr.translatable) IN (:ids)')
            ->andWhere('tr.title IS NOT NULL')
            ->andWhere("tr.title <> ''")
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getArrayResult()
        ;

        $titles = [];
        foreach ($rows as $row) {
            $titles[(int) $row['id']][$row['locale']] = $row['title'];
        }

        return $titles;
    }

    /**
     * @param array<mixed>                      $nodes
     * @param array<int, array<string, string>> $titles
     *
     * @return array<mixed>
     */
    private function decorate(array $nodes, array $titles, bool $parentHidden): array
    {
        foreach ($nodes as $key => $node) {
            if (!is_array($node)) {
                continue;
            }

            $hidden = $parentHidden || false === ($node['online'] ?? true);
            $node['titles'] = $titles[(int) ($node['id'] ?? 0)] ?? [];
            $node['hidden'] = $hidden;
            if (is_array($node['__children'] ?? null)) {
                $node['__children'] = $this->decorate($node['__children'], $titles, $hidden);
            }
            $nodes[$key] = $node;
        }

        return $nodes;
    }
}

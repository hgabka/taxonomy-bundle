<?php

namespace Hgabka\TaxonomyBundle\Api;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use InvalidArgumentException;
use stdClass;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The headless API form of the taxonomies and the terms: what a frontend gets. Only the terms that are there for the site
 * (online, below no offline term, with a title in the language), never the hidden root.
 *
 * The full form of a term: {id, taxonomy, locale, title, slug, level, parentId, path, translations}; the summary (for lists,
 * and for the terms of a page): {id, taxonomy, title, slug, path}. A normalizer of the project may add keys to both.
 */
final readonly class TermSerializer
{
    public const string PATH_SEPARATOR = ' › ';

    /**
     * @param iterable<TermNormalizerInterface> $normalizers
     */
    public function __construct(
        private TermRepository $terms,
        private TermResolver $resolver,
        private TaxonomyRegistry $taxonomies,
        private TranslatorInterface $translator,
        #[AutowireIterator('hgabka_taxonomy.term_normalizer')]
        private iterable $normalizers = [],
    ) {
    }

    /**
     * The taxonomies of the configuration: {code, name (in the language), maxDepth (null: unlimited), hierarchical}.
     *
     * @throws InvalidArgumentException
     *
     * @return list<array<string, mixed>>
     */
    public function serializeTaxonomies(string $locale): array
    {
        return array_values(array_map(fn (TaxonomyDefinition $taxonomy): array => [
            'code' => $taxonomy->getCode(),
            'name' => $this->translator->trans($taxonomy->getName(), [], 'messages', $locale),
            'maxDepth' => $taxonomy->getMaxDepth(),
            'hierarchical' => $taxonomy->isHierarchical(),
        ], $this->taxonomies->all()));
    }

    /**
     * The full form of a term.
     *
     * @return array<string, mixed>
     */
    public function serialize(Term $term, string $locale): array
    {
        $parent = $term->getParent();
        $translations = [];
        foreach ($term->getLocales() as $termLocale) {
            $translations[$termLocale] = ['title' => $term->getTitle($termLocale), 'slug' => $term->getSlug($termLocale)];
        }

        return $this->extend($term, $locale, [
            'id' => $term->getId(),
            'taxonomy' => $term->getTaxonomy(),
            'locale' => $locale,
            'title' => $term->getTitle($locale),
            'slug' => $term->getSlug($locale),
            'level' => $term->getLevel(),
            'parentId' => null === $parent || $parent->isRoot() ? null : $parent->getId(),
            'path' => $this->path($term, $locale),
            'translations' => [] === $translations ? new stdClass() : $translations,
        ]);
    }

    /**
     * The summary of a term.
     *
     * @return array<string, mixed>
     */
    public function serializeSummary(Term $term, string $locale): array
    {
        return $this->extend($term, $locale, [
            'id' => $term->getId(),
            'taxonomy' => $term->getTaxonomy(),
            'title' => $term->getTitle($locale),
            'slug' => $term->getSlug($locale),
            'path' => $this->path($term, $locale),
        ]);
    }

    /**
     * The terms of a taxonomy as a list in the order of the tree (the summary of each, and its level).
     *
     * @return list<array<string, mixed>>
     */
    public function serializeList(string $taxonomy, string $locale): array
    {
        return array_map(fn (Term $term): array => $this->serializeSummary($term, $locale) + ['level' => $term->getLevel()], $this->terms->getTree($taxonomy, $locale));
    }

    /**
     * The terms of a taxonomy as a tree: the top terms, each with its "children". A term whose parent is not there in the
     * language (it has no title in it) hangs on the nearest term above it that is, or on the top.
     *
     * @return list<array<string, mixed>>
     */
    public function serializeTree(string $taxonomy, string $locale): array
    {
        $terms = $this->terms->getTree($taxonomy, $locale);

        $present = [];
        foreach ($terms as $term) {
            $present[(int) $term->getId()] = true;
        }

        // the ids of the children of a term (0: the top), in the order of the tree
        $nodes = [];
        $children = [];
        foreach ($terms as $term) {
            $above = $term->getParent();
            while (null !== $above && !$above->isRoot() && !isset($present[(int) $above->getId()])) {
                $above = $above->getParent();
            }

            $nodes[(int) $term->getId()] = $this->serializeSummary($term, $locale) + ['level' => $term->getLevel()];
            $children[null === $above || $above->isRoot() ? 0 : (int) $above->getId()][] = (int) $term->getId();
        }

        return $this->branch(0, $nodes, $children);
    }

    /**
     * The terms an entity has in a field: a list of summaries (a field of many terms), the summary or null (a field of one).
     *
     * @throws InvalidArgumentException
     * @throws InvalidTermFieldException
     *
     * @return null|array<string, mixed>|list<array<string, mixed>>
     */
    public function serializeFor(object $entity, string $field, string $locale): ?array
    {
        $terms = $this->resolver->termsOf($entity, $field, $locale);
        $summaries = array_map(fn (Term $term): array => $this->serializeSummary($term, $locale), $terms);

        return $this->isMultiple($entity, $field) ? $summaries : ($summaries[0] ?? null);
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @param array<int, list<int>>            $children
     *
     * @return list<array<string, mixed>>
     */
    private function branch(int $parent, array $nodes, array $children): array
    {
        $branch = [];
        foreach ($children[$parent] ?? [] as $id) {
            $branch[] = $nodes[$id] + ['children' => $this->branch($id, $nodes, $children)];
        }

        return $branch;
    }

    /**
     * The path of titles to the term ("Parfüm › Női").
     */
    private function path(Term $term, string $locale): string
    {
        return implode(self::PATH_SEPARATOR, array_map(static fn (Term $t): string => (string) $t->getTitle($locale), $this->resolver->breadcrumb($term, $locale)));
    }

    /**
     * The keys of the normalizers of the project are added, the keys of the bundle stay.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function extend(Term $term, string $locale, array $data): array
    {
        foreach ($this->normalizers as $normalizer) {
            if ($normalizer->supports($term)) {
                $data += $normalizer->normalize($term, $locale);
            }
        }

        return $data;
    }

    /**
     * @throws InvalidTermFieldException
     * @throws InvalidArgumentException
     */
    private function isMultiple(object $entity, string $field): bool
    {
        return $this->resolver->isMultiple($entity, $field);
    }
}

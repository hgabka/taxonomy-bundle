<?php

namespace Hgabka\TaxonomyBundle\Twig;

use Doctrine\ORM\Mapping\MappingException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Query\TermQueryHelper;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Taxonomy\TermScope;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The terms in the templates of the site. The language is the one of the request unless it is given; only the terms that
 * are there for the site (online, with a title in the language) are given. The URL of a term is not here: it is the route
 * of the project, the bundle gives the slug (term.slug(locale)).
 */
final class TaxonomyExtension extends AbstractExtension
{
    public function __construct(
        private readonly TermResolver $resolver,
        private readonly TermRepository $terms,
        private readonly TermQueryHelper $queries,
        private readonly RequestStack $requests,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('terms_of', $this->termsOf(...)),
            new TwigFunction('effective_terms_of', $this->effectiveTermsOf(...)),
            new TwigFunction('term_tree', $this->tree(...)),
            new TwigFunction('term_breadcrumb', $this->breadcrumb(...)),
            new TwigFunction('term_count', $this->count(...)),
        ];
    }

    /**
     * The terms the entity has in the field.
     *
     * @throws InvalidArgumentException
     * @throws InvalidTermFieldException
     *
     * @return list<Term>
     */
    public function termsOf(object $entity, string $field, ?string $locale = null): array
    {
        return $this->resolver->termsOf($entity, $field, $locale ?? $this->locale());
    }

    /**
     * The terms the entity has in the field, and the terms above them.
     *
     * @throws InvalidArgumentException
     * @throws InvalidTermFieldException
     *
     * @return list<Term>
     */
    public function effectiveTermsOf(object $entity, string $field, ?string $locale = null): array
    {
        return $this->resolver->effectiveTermsOf($entity, $field, $locale ?? $this->locale());
    }

    /**
     * All the terms of a taxonomy in the order of the tree (a term has its level: term.level).
     *
     * @return list<Term>
     */
    public function tree(string $taxonomy, ?string $locale = null): array
    {
        return $this->terms->getTree($taxonomy, $locale ?? $this->locale());
    }

    /**
     * The path to the term: the terms above it, and the term.
     *
     * @return list<Term>
     */
    public function breadcrumb(Term $term, ?string $locale = null): array
    {
        return $this->resolver->breadcrumb($term, $locale ?? $this->locale());
    }

    /**
     * How many entities of the class belong to the term ("subtree": with its subterms, "exact": only it).
     *
     * @param class-string $class
     *
     * @throws InvalidArgumentException
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws InvalidTermFieldException
     * @throws MappingException
     */
    public function count(Term $term, string $class, string $field, string $scope = 'subtree'): int
    {
        return $this->queries->count($term, $class, $field, TermScope::from($scope));
    }

    private function locale(): ?string
    {
        return $this->requests->getCurrentRequest()?->getLocale();
    }
}

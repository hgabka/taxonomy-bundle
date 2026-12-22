<?php

namespace Hgabka\TaxonomyBundle\Controller;

use Doctrine\ORM\NonUniqueResultException;
use Hgabka\TaxonomyBundle\Api\TermSerializer;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Read-only JSON API of the taxonomies and the terms (for headless frontends), like the one of the pages.
 *
 * Opt-in: import "@HgabkaTaxonomyBundle/config/routing_api.yaml" with the prefix you want (e.g. /api/v1). Only the terms that
 * are there for the site are given (online, below no offline term, with a title in the language); an unknown taxonomy or
 * language, and a term that is not there, is a 404.
 */
#[AsController]
readonly class TermApiController
{
    public function __construct(
        private TermSerializer $serializer,
        private TermResolver $resolver,
        private TermRepository $terms,
        private TaxonomyRegistry $taxonomies,
        private HgabkaUtils $utils,
        #[Autowire(param: 'hgabka_taxonomy.api.cache_max_age')]
        private int $cacheMaxAge = 300,
    ) {
    }

    /**
     * The taxonomies, with the names in a language (query "locale", by default the default language of the project).
     *
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     */
    #[Route('/taxonomies', name: 'hgabka_taxonomy_api_taxonomies', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function taxonomies(Request $request): JsonResponse
    {
        $locale = (string) $request->query->get('locale', $this->utils->getDefaultLocale());
        $this->assertLocale($request, $locale);

        return $this->respond($request, ['locale' => $locale, 'taxonomies' => $this->serializer->serializeTaxonomies($locale)]);
    }

    /**
     * The terms of a taxonomy in a language: a list in the order of the tree (each with its level), or with "tree=1" a
     * tree (each term has its "children").
     *
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     */
    #[Route('/taxonomies/{code}/{locale}/terms', name: 'hgabka_taxonomy_api_terms', requirements: ['code' => '[a-z][a-z0-9_]*'], options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function terms(Request $request, string $code, string $locale): JsonResponse
    {
        $this->assertLocale($request, $locale);
        $this->assertTaxonomy($code);

        $tree = in_array($request->query->get('tree'), ['1', 'true'], true);

        return $this->respond($request, [
            'taxonomy' => $code,
            'locale' => $locale,
            'terms' => $tree ? $this->serializer->serializeTree($code, $locale) : $this->serializer->serializeList($code, $locale),
        ]);
    }

    /**
     * A term by its slug: its full form, the terms above it ("ancestors"), the ones directly below it ("children"), and the
     * "canonicalSlug": the slug of the term in this language (the slug of another language of the term finds it too, the
     * frontend goes to the canonical one).
     *
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     */
    #[Route('/taxonomies/{code}/{locale}/terms/{slug}', name: 'hgabka_taxonomy_api_term', requirements: ['code' => '[a-z][a-z0-9_]*'], options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function term(Request $request, string $code, string $locale, string $slug): JsonResponse
    {
        $this->assertLocale($request, $locale);
        $this->assertTaxonomy($code);

        $resolved = $this->resolver->resolve($code, $slug, $locale);
        if (null === $resolved) {
            throw new NotFoundHttpException('No term found for slug ' . $slug);
        }

        $term = $resolved->term;
        $ancestors = array_values(array_filter($this->resolver->breadcrumb($term, $locale), static fn (Term $t): bool => $t !== $term));
        $children = array_values(array_filter(
            $this->terms->getTree($code, $locale),
            static fn (Term $t): bool => $t->getParent()?->getId() === $term->getId(),
        ));

        return $this->respond($request, $this->serializer->serialize($term, $locale) + [
            'canonicalSlug' => $resolved->canonicalSlug,
            'ancestors' => array_map(fn (Term $t): array => $this->serializer->serializeSummary($t, $locale), $ancestors),
            'children' => array_map(fn (Term $t): array => $this->serializer->serializeSummary($t, $locale), $children),
        ]);
    }

    /**
     * @throws NotFoundHttpException
     * @throws ParameterNotFoundException
     */
    private function assertLocale(Request $request, string $locale): void
    {
        if (!in_array($locale, $this->utils->getAvailableLocales(), true)) {
            throw new NotFoundHttpException('Locale not enabled: ' . $locale);
        }

        $request->setLocale($locale);
    }

    /**
     * @throws NotFoundHttpException
     */
    private function assertTaxonomy(string $code): void
    {
        if (!$this->taxonomies->has($code)) {
            throw new NotFoundHttpException('No taxonomy: ' . $code);
        }
    }

    /**
     * Same for everybody and never part of a session: cacheable, validated by the ETag.
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    private function respond(Request $request, array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->setPublic();
        $response->setMaxAge($this->cacheMaxAge);
        $response->setEtag(md5((string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Tests\Api;

use Hgabka\TaxonomyBundle\Api\TermSerializer;
use Hgabka\TaxonomyBundle\Controller\TermApiController;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * @coversNothing
 */
class TermApiControllerTest extends OrmTestCase
{
    private TermApiController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $utils = new HgabkaUtils(new Container(new ParameterBag(['requiredlocales' => 'hu|en', 'defaultlocale' => 'hu', 'locale' => 'hu'])));
        $resolver = new TermResolver($this->terms, $this->fields, $this->registry, $this->assigner);
        $this->controller = new TermApiController(
            new TermSerializer($this->terms, $resolver, $this->taxonomies, new IdentityTranslator()),
            $resolver,
            $this->terms,
            $this->taxonomies,
            $utils,
            120,
        );
    }

    public function testTheTaxonomiesAreListedInALanguage(): void
    {
        $response = $this->controller->taxonomies(new Request(['locale' => 'en']));

        $data = $this->data($response);
        self::assertSame('en', $data['locale']);
        self::assertSame(['tags', 'sections', 'categories'], array_column($data['taxonomies'], 'code'));
    }

    public function testAnUnknownLanguageIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->taxonomies(new Request(['locale' => 'de']));
    }

    public function testTheTermsOfATaxonomyAreAListOrATree(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $this->term('categories', ['hu' => 'Női'], $perfume);

        $list = $this->data($this->controller->terms(new Request(), 'categories', 'hu'));
        $tree = $this->data($this->controller->terms(new Request(['tree' => '1']), 'categories', 'hu'));

        self::assertSame(['Parfüm', 'Női'], array_column($list['terms'], 'title'));
        self::assertSame(['Parfüm'], array_column($tree['terms'], 'title'));
        self::assertSame(['Női'], array_column($tree['terms'][0]['children'], 'title'));
        self::assertSame('categories', $list['taxonomy']);
    }

    public function testAnUnknownTaxonomyIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->terms(new Request(), 'nothing', 'hu');
    }

    public function testATermHasItsAncestorsAndChildren(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->term('categories', ['hu' => 'Virágos'], $women);
        $this->term('categories', ['hu' => 'Férfi'], $perfume);

        $data = $this->data($this->controller->term(new Request(), 'categories', 'hu', 'noi'));

        self::assertSame('Női', $data['title']);
        self::assertSame('noi', $data['canonicalSlug']);
        self::assertSame(['Parfüm'], array_column($data['ancestors'], 'title'));
        self::assertSame(['Virágos'], array_column($data['children'], 'title'), 'only the first level below');
        self::assertSame('Parfüm › Női', $data['path']);
    }

    public function testTheSlugOfAnotherLanguageGivesTheCanonicalSlug(): void
    {
        $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);

        $data = $this->data($this->controller->term(new Request(), 'tags', 'hu', 'beauty'));

        self::assertSame('szepseg', $data['canonicalSlug'], 'the frontend goes there, the API does not redirect');
        self::assertSame('Szépség', $data['title']);
    }

    public function testATermThatIsNotThereIsA404(): void
    {
        $this->term('tags', ['en' => 'English only']);
        $this->term('tags', ['hu' => 'Rejtett'], null, false);

        foreach ([['hu', 'english-only'], ['hu', 'rejtett'], ['hu', 'nincs']] as [$locale, $slug]) {
            try {
                $this->controller->term(new Request(), 'tags', $locale, $slug);
                self::fail($slug . ' was found');
            } catch (NotFoundHttpException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheResponseIsCacheableAndValidatedByTheEtag(): void
    {
        $this->term('tags', ['hu' => 'Szépség']);

        $first = $this->controller->terms(new Request(), 'tags', 'hu');

        self::assertTrue($first->headers->getCacheControlDirective('public'));
        self::assertSame(120, (int) $first->headers->getCacheControlDirective('max-age'));
        $etag = $first->headers->get('ETag');
        self::assertNotNull($etag);

        $revalidate = new Request();
        $revalidate->headers->set('If-None-Match', $etag);
        self::assertSame(304, $this->controller->terms($revalidate, 'tags', 'hu')->getStatusCode());
    }

    /**
     * @return array<string, mixed>
     */
    private function data(JsonResponse $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        self::assertIsArray($data);

        return $data;
    }
}

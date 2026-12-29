<?php

namespace Hgabka\TaxonomyBundle\Tests\Controller;

use Hgabka\TaxonomyBundle\Attribute\MapTerm;
use Hgabka\TaxonomyBundle\Controller\ArgumentResolver\TermValueResolver;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\TermRedirectException;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @coversNothing
 */
class TermValueResolverTest extends OrmTestCase
{
    private TermValueResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = new TermValueResolver(new TermResolver($this->terms, $this->fields, $this->registry, $this->assigner));
    }

    public function testTheTermOfTheSlugIsTheArgument(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);

        self::assertSame([$term], [...$this->resolver->resolve($this->request('szepseg'), $this->argument())]);
    }

    public function testAnUnknownSlugIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        [...$this->resolver->resolve($this->request('nincs'), $this->argument())];
    }

    public function testAnOfflineTermIsA404(): void
    {
        $this->term('tags', ['hu' => 'Rejtett'], null, false);

        $this->expectException(NotFoundHttpException::class);

        [...$this->resolver->resolve($this->request('rejtett'), $this->argument())];
    }

    public function testTheSlugOfAnotherLanguageGoesToTheRightOne(): void
    {
        $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);

        try {
            [...$this->resolver->resolve($this->request('beauty', 'hu'), $this->argument())];
            self::fail('it did not redirect');
        } catch (TermRedirectException $redirect) {
            self::assertSame('tag', $redirect->route);
            self::assertSame(['slug' => 'szepseg'], $redirect->parameters);
            self::assertSame(['page' => '2'], $redirect->query, 'the query stays');
        }
    }

    public function testTheParameterOfTheSlugCanBeChosen(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $request = new Request();
        $request->setLocale('hu');
        $request->attributes->set('tag', 'szepseg');

        self::assertSame([$term], [...$this->resolver->resolve($request, $this->argument(parameter: 'tag'))]);
    }

    public function testAnArgumentThatIsNoTermOrHasNoAttributeIsLeftAlone(): void
    {
        $this->term('tags', ['hu' => 'Szépség']);

        self::assertSame([], [...$this->resolver->resolve($this->request('szepseg'), $this->argument('string'))]);
        self::assertSame([], [...$this->resolver->resolve($this->request('szepseg'), new ArgumentMetadata('term', Term::class, false, false, null))]);
    }

    private function argument(?string $type = Term::class, string $taxonomy = 'tags', string $parameter = 'slug'): ArgumentMetadata
    {
        return new ArgumentMetadata('term', $type, false, false, null, false, [new MapTerm($taxonomy, $parameter)]);
    }

    private function request(string $slug, string $locale = 'hu'): Request
    {
        $request = new Request(['page' => '2']);
        $request->setLocale($locale);
        $request->attributes->set('slug', $slug);
        $request->attributes->set('_route', 'tag');
        $request->attributes->set('_route_params', ['slug' => $slug]);

        return $request;
    }
}

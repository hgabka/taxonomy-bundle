<?php

namespace Hgabka\TaxonomyBundle\Tests\Taxonomy;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TermResolverTest extends OrmTestCase
{
    private TermResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = new TermResolver($this->terms, $this->fields, $this->registry, $this->assigner);
    }

    public function testASlugOfTheLanguageFindsTheTerm(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);

        $resolved = $this->resolver->resolve('tags', 'szepseg', 'hu');

        self::assertNotNull($resolved);
        self::assertSame($term, $resolved->term);
        self::assertSame('szepseg', $resolved->canonicalSlug);
        self::assertFalse($resolved->redirect);
    }

    public function testTheSlugOfAnotherLanguageFindsItWithTheRightSlugToGoTo(): void
    {
        $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);

        $resolved = $this->resolver->resolve('tags', 'beauty', 'hu');

        self::assertNotNull($resolved);
        self::assertTrue($resolved->redirect);
        self::assertSame('szepseg', $resolved->canonicalSlug, 'the slug of the language of the request');
    }

    public function testATermThatHasNoTitleInTheLanguageIsNotThere(): void
    {
        $this->term('tags', ['en' => 'Beauty']);

        self::assertNull($this->resolver->resolve('tags', 'beauty', 'hu'));
        self::assertNotNull($this->resolver->resolve('tags', 'beauty', 'en'));
    }

    public function testAnUnknownSlugAnOfflineTermAndAnotherTaxonomyAreNotThere(): void
    {
        $this->term('tags', ['hu' => 'Rejtett'], null, false);
        $this->term('categories', ['hu' => 'Parfüm']);

        self::assertNull($this->resolver->resolve('tags', 'nincs', 'hu'));
        self::assertNull($this->resolver->resolve('tags', 'rejtett', 'hu'));
        self::assertNotNull($this->resolver->resolve('tags', 'rejtett', 'hu', false), 'the admin finds it');
        self::assertNull($this->resolver->resolve('tags', 'parfum', 'hu'), 'it is of another taxonomy');
    }

    public function testTheBreadcrumbIsTheTermsAboveAndTheTermWithoutTheRoot(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $flower = $this->term('categories', ['hu' => 'Virágos'], $women);
        $this->em->refresh($flower);

        self::assertSame(['Parfüm', 'Női', 'Virágos'], $this->titles($this->resolver->breadcrumb($flower)));
        self::assertSame(['Parfüm'], $this->titles($this->resolver->breadcrumb($perfume)));
    }

    public function testTheBreadcrumbLeavesOutWhatHasNoTitleInTheLanguage(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm', 'en' => 'Perfume']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->em->refresh($women);

        self::assertSame(['Perfume'], $this->titles($this->resolver->breadcrumb($women, 'en'), 'en'), 'the subterm has no English title');
    }

    public function testTheTermsOfAnEntityAreInTheOrderOfTheTreeAndOnlyTheVisibleOnes(): void
    {
        $b = $this->term('tags', ['hu' => 'B']);
        $a = $this->term('tags', ['hu' => 'A']);
        $offline = $this->term('tags', ['hu' => 'Rejtett'], null, false);
        $post = $this->post(null, $a, $offline, $b);

        // the tree has B before A (made first): the order of the tree, not the order they were chosen in
        self::assertSame(['B', 'A'], $this->titles($this->resolver->termsOf($post, 'topics')));
    }

    public function testAFieldOfOneTermGivesOneOrNone(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $with = $this->post($perfume);
        $without = $this->post(null);

        self::assertSame(['Parfüm'], $this->titles($this->resolver->termsOf($with, 'mainCategory')));
        self::assertSame([], $this->resolver->termsOf($without, 'mainCategory'));
    }

    public function testTheTermsOfAnEntityAreOfTheLanguage(): void
    {
        $both = $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);
        $onlyHu = $this->term('tags', ['hu' => 'Haj']);
        $post = $this->post(null, $both, $onlyHu);

        self::assertSame(['Szépség', 'Haj'], $this->titles($this->resolver->termsOf($post, 'topics', 'hu')));
        self::assertSame(['Beauty'], $this->titles($this->resolver->termsOf($post, 'topics', 'en'), 'en'));
    }

    public function testTheEffectiveTermsHaveTheTermsAboveToo(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $flower = $this->term('categories', ['hu' => 'Virágos'], $women);
        $jewel = $this->term('categories', ['hu' => 'Ékszer']);
        $post = $this->post($flower);
        $other = $this->post($women);

        self::assertSame(['Parfüm', 'Női', 'Virágos'], $this->titles($this->resolver->effectiveTermsOf($post, 'mainCategory')));
        self::assertSame(['Parfüm', 'Női'], $this->titles($this->resolver->effectiveTermsOf($other, 'mainCategory')));
        unset($jewel);
    }

    public function testTheEffectiveTermsAreEachOnce(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $men = $this->term('categories', ['hu' => 'Férfi'], $perfume);
        $post = $this->post(null);
        $post->getRelated()->add($women);
        $post->getRelated()->add($men);
        $this->em->flush();

        self::assertSame(['Parfüm', 'Női', 'Férfi'], $this->titles($this->resolver->effectiveTermsOf($post, 'related')), 'the term above is once');
    }

    /**
     * @param list<Term> $terms
     *
     * @return list<string>
     */
    private function titles(array $terms, string $locale = 'hu'): array
    {
        return array_map(static fn (Term $t): string => (string) $t->getTitle($locale), $terms);
    }

    private function post(?Term $main, Term ...$topics): Post
    {
        $post = new Post();
        $post->setMainCategory($main);
        foreach ($topics as $topic) {
            $post->getTopics()->add($topic);
        }
        $this->em->persist($post);
        $this->em->flush();

        return $post;
    }
}

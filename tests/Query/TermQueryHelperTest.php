<?php

namespace Hgabka\TaxonomyBundle\Tests\Query;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Query\TermQueryHelper;
use Hgabka\TaxonomyBundle\Taxonomy\TermMatch;
use Hgabka\TaxonomyBundle\Taxonomy\TermScope;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use InvalidArgumentException;

/**
 * @coversNothing
 */
class TermQueryHelperTest extends OrmTestCase
{
    private TermQueryHelper $helper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->helper = new TermQueryHelper($this->fields, $this->terms, $this->registry);
    }

    public function testAFieldOfManyTermsIsFilteredByATerm(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $this->post('Egy', null, $beauty, $hair);
        $this->post('Kettő', null, $hair);
        $this->post('Három');

        self::assertSame(['Egy'], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'topics', $beauty)));
        self::assertSame(['Egy', 'Kettő'], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'topics', $hair)));
    }

    public function testAFieldOfOneTermIsFilteredByATerm(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $jewel = $this->term('categories', ['hu' => 'Ékszer']);
        $this->post('Egy', $perfume);
        $this->post('Kettő', $jewel);
        $this->post('Három');

        self::assertSame(['Egy'], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $perfume)));
    }

    public function testTheEntityOfASubtermIsInTheTermAboveItButNotTheOtherWay(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->post('Általános', $perfume);
        $this->post('Női', $women);
        $this->fresh($perfume, $women);

        self::assertEqualsCanonicalizing(['Általános', 'Női'], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $perfume)), 'the subterm is in the term above');
        self::assertSame(['Női'], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $women)), 'not the other way');
    }

    public function testTheExactScopeIsOnlyThatTerm(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->post('Általános', $perfume);
        $this->post('Női', $women);
        $this->fresh($perfume, $women);

        self::assertSame(['Általános'], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $perfume, TermScope::Exact)));
    }

    public function testAnEntityWithTwoSubtermsIsOneRowAndThePaginatorIsRight(): void
    {
        $parent = $this->term('categories', ['hu' => 'Szülő']);
        $a = $this->term('categories', ['hu' => 'A'], $parent);
        $b = $this->term('categories', ['hu' => 'B'], $parent);
        // the field of many terms is "related" (the leaves only: the categories), "topics" takes the tags: use a tag tree
        $this->fresh($parent, $a, $b);
        $tags = $this->term('tags', ['hu' => 'Egy']);
        $tags2 = $this->term('tags', ['hu' => 'Kettő']);
        $this->post('Sok', null, $tags, $tags2);
        $this->post('Egy', null, $tags);

        $qb = $this->helper->filterByTerms($this->posts(), 'p', 'topics', [$tags, $tags2]);

        self::assertSame(['Egy', 'Sok'], $this->titles($qb), 'an entity of both is once');
        self::assertCount(2, new Paginator($qb->getQuery(), true), 'the paginator counts right');
    }

    public function testManyTermsAnyOrAll(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $this->post('Mindkettő', null, $beauty, $hair);
        $this->post('Csak szépség', null, $beauty);
        $this->post('Csak haj', null, $hair);

        self::assertSame(['Csak haj', 'Csak szépség', 'Mindkettő'], $this->titles($this->helper->filterByTerms($this->posts(), 'p', 'topics', [$beauty, $hair])), 'any');
        self::assertSame(['Mindkettő'], $this->titles($this->helper->filterByTerms($this->posts(), 'p', 'topics', [$beauty, $hair], TermMatch::All)), 'all');
    }

    public function testWithoutTermsNothingIsFiltered(): void
    {
        $this->post('Egy');

        self::assertSame(['Egy'], $this->titles($this->helper->filterByTerms($this->posts(), 'p', 'topics', [])));
    }

    public function testAnOfflineTermAndWhatIsBelowItGiveNothing(): void
    {
        $offline = $this->term('categories', ['hu' => 'Rejtett'], null, false);
        $child = $this->term('categories', ['hu' => 'Gyerek'], $offline);
        $this->post('Rejtett', $offline);
        $this->post('Gyerek', $child);
        $this->fresh($offline, $child);

        self::assertSame([], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $offline)));
        self::assertSame([], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $offline, TermScope::Exact)));
        self::assertSame([], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $child)));
        self::assertEqualsCanonicalizing(['Rejtett', 'Gyerek'], $this->titles($this->helper->filterByTerm($this->posts(), 'p', 'mainCategory', $offline, TermScope::Subtree, false)), 'the admin asks for all of it');
    }

    public function testItGoesWithTheOtherConditionsAndTheJoinsOfTheQuery(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $this->post('A', null, $beauty);
        $this->post('B', null, $beauty);
        $this->post('C');

        $qb = $this->posts()->andWhere("p.title <> 'B'");
        $this->helper->filterByTerm($qb, 'p', 'topics', $beauty);
        $this->helper->filterByTerm($qb, 'p', 'topics', $beauty);

        self::assertSame(['A'], $this->titles($qb), 'two filters and an own condition, the parameters do not collide');
    }

    public function testTheCountOfAnEntityIsOnce(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $this->post('Egy', null, $beauty, $hair);
        $this->post('Kettő', null, $beauty);

        self::assertSame(2, $this->helper->count($beauty, Post::class, 'topics'));
        self::assertSame(1, $this->helper->count($hair, Post::class, 'topics'));
    }

    public function testTheAliasHasToBeTheRootOfTheQuery(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);

        $this->expectException(InvalidArgumentException::class);

        $this->helper->filterByTerm($this->posts(), 'x', 'topics', $beauty);
    }

    public function testAPropertyThatIsNoTermFieldIsRefused(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);

        $this->expectException(InvalidTermFieldException::class);

        $this->helper->filterByTerm($this->posts(), 'p', 'title', $beauty);
    }

    private function post(string $title, ?Term $main = null, Term ...$topics): Post
    {
        $post = new Post();
        $post->title = $title;
        $post->setMainCategory($main);
        foreach ($topics as $topic) {
            $post->getTopics()->add($topic);
        }
        $this->em->persist($post);
        $this->em->flush();

        return $post;
    }

    private function posts(): QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('p')->from(Post::class, 'p')->orderBy('p.title');
    }

    /**
     * @return list<string>
     */
    private function titles(QueryBuilder $qb): array
    {
        /** @var list<Post> $posts */
        $posts = $qb->getQuery()->getResult();

        return array_map(static fn (Post $p): string => $p->title, $posts);
    }

    private function fresh(Term ...$terms): void
    {
        foreach ($terms as $term) {
            $this->em->refresh($term);
        }
    }
}

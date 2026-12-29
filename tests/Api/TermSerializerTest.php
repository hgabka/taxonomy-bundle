<?php

namespace Hgabka\TaxonomyBundle\Tests\Api;

use Hgabka\TaxonomyBundle\Api\TermNormalizerInterface;
use Hgabka\TaxonomyBundle\Api\TermSerializer;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * @coversNothing
 */
class TermSerializerTest extends OrmTestCase
{
    public function testTheTaxonomiesAreTheConfiguredOnes(): void
    {
        $taxonomies = $this->serializer()->serializeTaxonomies('hu');

        self::assertSame(['tags', 'sections', 'categories'], array_column($taxonomies, 'code'));
        self::assertSame(['code' => 'tags', 'name' => 'taxonomy.tags', 'maxDepth' => 1, 'hierarchical' => false], $taxonomies[0]);
        self::assertNull($taxonomies[2]['maxDepth'], 'unlimited');
        self::assertTrue($taxonomies[2]['hierarchical']);
    }

    public function testTheFullFormOfATerm(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm', 'en' => 'Perfume']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->em->refresh($women);

        $data = $this->serializer()->serialize($women, 'hu');

        self::assertSame($women->getId(), $data['id']);
        self::assertSame('categories', $data['taxonomy']);
        self::assertSame('hu', $data['locale']);
        self::assertSame('Női', $data['title']);
        self::assertSame('noi', $data['slug']);
        self::assertSame(2, $data['level']);
        self::assertSame($perfume->getId(), $data['parentId']);
        self::assertSame('Parfüm › Női', $data['path']);
        self::assertSame(['hu' => ['title' => 'Női', 'slug' => 'noi']], $data['translations']);
    }

    public function testATopTermHasNoParentId(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm', 'en' => 'Perfume']);

        $data = $this->serializer()->serialize($perfume, 'en');

        self::assertNull($data['parentId'], 'the hidden root is not a parent for the site');
        self::assertSame('Perfume', $data['title']);
        self::assertSame(['hu' => ['title' => 'Parfüm', 'slug' => 'parfum'], 'en' => ['title' => 'Perfume', 'slug' => 'perfume']], $data['translations']);
    }

    public function testTheSummaryOfATerm(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->em->refresh($women);

        self::assertSame(
            ['id' => $women->getId(), 'taxonomy' => 'categories', 'title' => 'Női', 'slug' => 'noi', 'path' => 'Parfüm › Női'],
            $this->serializer()->serializeSummary($women, 'hu'),
        );
    }

    public function testTheListIsInTheOrderOfTheTreeWithTheLevels(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->term('categories', ['hu' => 'Ékszer']);

        $list = $this->serializer()->serializeList('categories', 'hu');

        self::assertSame(['Parfüm', 'Női', 'Ékszer'], array_column($list, 'title'));
        self::assertSame([1, 2, 1], array_column($list, 'level'));
    }

    public function testTheListHasOnlyTheTermsOfTheLanguageAndTheVisibleOnes(): void
    {
        $this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']);
        $this->term('tags', ['hu' => 'Csak magyar']);
        $this->term('tags', ['hu' => 'Rejtett', 'en' => 'Hidden'], null, false);

        self::assertSame(['Beauty'], array_column($this->serializer()->serializeList('tags', 'en'), 'title'));
        self::assertSame(['Szépség', 'Csak magyar'], array_column($this->serializer()->serializeList('tags', 'hu'), 'title'));
    }

    public function testTheTreeIsNested(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->term('categories', ['hu' => 'Virágos'], $women);
        $this->term('categories', ['hu' => 'Férfi'], $perfume);
        $this->term('categories', ['hu' => 'Ékszer']);

        $tree = $this->serializer()->serializeTree('categories', 'hu');

        self::assertSame(['Parfüm', 'Ékszer'], array_column($tree, 'title'));
        self::assertSame(['Női', 'Férfi'], array_column($tree[0]['children'], 'title'));
        self::assertSame(['Virágos'], array_column($tree[0]['children'][0]['children'], 'title'));
        self::assertSame([], $tree[1]['children']);
    }

    public function testATermWhoseParentIsNotThereInTheLanguageHangsOnTheNearestThatIs(): void
    {
        $top = $this->term('categories', ['hu' => 'Fent', 'en' => 'Top']);
        $middle = $this->term('categories', ['hu' => 'Középen'], $top);
        $this->term('categories', ['hu' => 'Lent', 'en' => 'Bottom'], $middle);

        $tree = $this->serializer()->serializeTree('categories', 'en');

        self::assertSame(['Top'], array_column($tree, 'title'));
        self::assertSame(['Bottom'], array_column($tree[0]['children'], 'title'), 'the middle one has no English title');
    }

    public function testTheTermsOfAnEntityAreAListOrOneOrNone(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $post = new Post();
        $post->setMainCategory($perfume);
        $post->getTopics()->add($beauty);
        $post->getTopics()->add($hair);
        $empty = new Post();
        $this->em->persist($post);
        $this->em->persist($empty);
        $this->em->flush();
        $serializer = $this->serializer();

        self::assertSame(['Szépség', 'Haj'], array_column((array) $serializer->serializeFor($post, 'topics', 'hu'), 'title'));
        self::assertSame('Parfüm', $serializer->serializeFor($post, 'mainCategory', 'hu')['title'] ?? null, 'a field of one term: the term');
        self::assertNull($serializer->serializeFor($empty, 'mainCategory', 'hu'));
        self::assertSame([], $serializer->serializeFor($empty, 'topics', 'hu'));
    }

    public function testANormalizerAddsKeysButNeverReplacesTheOnesOfTheBundle(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $normalizer = new class implements TermNormalizerInterface {
            public function supports(Term $term): bool
            {
                return 'tags' === $term->getTaxonomy();
            }

            public function normalize(Term $term, string $locale): array
            {
                return ['color' => 'pink', 'title' => 'overwritten?'];
            }
        };
        $other = new class implements TermNormalizerInterface {
            public function supports(Term $term): bool
            {
                return false;
            }

            public function normalize(Term $term, string $locale): array
            {
                return ['never' => true];
            }
        };
        $serializer = $this->serializer([$normalizer, $other]);

        $summary = $serializer->serializeSummary($term, 'hu');
        $full = $serializer->serialize($term, 'hu');

        self::assertSame('pink', $summary['color']);
        self::assertSame('pink', $full['color']);
        self::assertSame('Szépség', $summary['title'], 'the key of the bundle stays');
        self::assertArrayNotHasKey('never', $full, 'a normalizer that does not support the term adds nothing');
    }

    /**
     * @param iterable<TermNormalizerInterface> $normalizers
     */
    private function serializer(iterable $normalizers = []): TermSerializer
    {
        return new TermSerializer($this->terms, new TermResolver($this->terms, $this->fields, $this->registry, $this->assigner), $this->taxonomies, new IdentityTranslator(), $normalizers);
    }
}

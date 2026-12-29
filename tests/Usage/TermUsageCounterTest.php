<?php

namespace Hgabka\TaxonomyBundle\Tests\Usage;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Article;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use ReflectionProperty;

/**
 * @coversNothing
 */
class TermUsageCounterTest extends OrmTestCase
{
    public function testATermThatIsNotUsedHasNoUses(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);

        self::assertSame([], $this->usage->usages($term));
        self::assertSame(0, $this->usage->count($term));
        self::assertSame([], $this->usage->countAll('tags'));
    }

    public function testTheFieldsOfManyAndOfOneTermAreCounted(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $this->post($perfume, $beauty, $hair);
        $this->post($perfume, $beauty);
        $this->post(null, $beauty);

        $usages = $this->usage->usages($beauty);
        self::assertCount(1, $usages);
        self::assertSame(Post::class, $usages[0]->class);
        self::assertSame('topics', $usages[0]->field);
        self::assertSame(3, $usages[0]->count);
        self::assertSame('Post', $usages[0]->getEntityName());
        self::assertSame(3, $this->usage->count($beauty));
        self::assertSame(1, $this->usage->count($hair));

        $category = $this->usage->usages($perfume);
        self::assertSame('mainCategory', $category[0]->field);
        self::assertSame(2, $category[0]->count);
    }

    public function testTheUsesOfAWholeTaxonomyComeTogether(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $unused = $this->term('tags', ['hu' => 'Köröm']);
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $this->post($perfume, $beauty, $hair);
        $this->post($perfume, $beauty);

        self::assertSame([$beauty->getId() => 2, $hair->getId() => 1], $this->usage->countAll('tags'));
        self::assertArrayNotHasKey($unused->getId(), $this->usage->countAll('tags'));
        self::assertSame([$perfume->getId() => 2], $this->usage->countAll('categories'));
        self::assertSame([], $this->usage->countAll('sections'));
    }

    public function testTheFieldsOfAParentEntityAreCounted(): void
    {
        $section = $this->term('sections', ['hu' => 'Blog']);
        $label = $this->term('tags', ['hu' => 'Cimke']);
        $article = new Article();
        $this->em->persist($article);
        $this->em->flush();

        // Article has a field of one term (section) and many (labels, from the mapped superclass)
        $reflection = new ReflectionProperty($article, 'section');
        $reflection->setValue($article, $section);
        $labels = new ReflectionProperty($article, 'labels');
        $labels->getValue($article)->add($label);
        $this->em->flush();

        self::assertSame(1, $this->usage->count($section));
        self::assertSame(1, $this->usage->count($label));
        self::assertSame('Article', $this->usage->usages($label)[0]->getEntityName());
    }

    public function testATermNotSavedYetHasNoUses(): void
    {
        self::assertSame([], $this->usage->usages(new Term('tags')));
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

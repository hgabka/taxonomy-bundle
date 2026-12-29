<?php

namespace Hgabka\TaxonomyBundle\Tests\Usage;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Usage\TermMerger;
use InvalidArgumentException;

/**
 * @coversNothing
 */
class TermMergerTest extends OrmTestCase
{
    public function testTheUsesMoveToTheOtherTermAndTheTermIsDeleted(): void
    {
        $from = $this->term('tags', ['hu' => 'Régi']);
        $to = $this->term('tags', ['hu' => 'Új']);
        $other = $this->term('tags', ['hu' => 'Más']);
        $a = $this->post(null, $from, $other);
        $b = $this->post(null, $from);
        $fromId = $from->getId();
        $this->em->refresh($from);

        $moved = $this->merger->merge($from, $to);

        self::assertSame(2, $moved);
        self::assertSame(['Más', 'Új'], $this->sorted($this->topicsOf($a)));
        self::assertSame(['Új'], $this->topicsOf($b));
        self::assertNull($this->em->find(Term::class, $fromId), 'the term is gone');
        self::assertTrue($this->terms->verify());
    }

    public function testAnEntityThatHasBothKeepsTheOtherOnce(): void
    {
        $from = $this->term('tags', ['hu' => 'Régi']);
        $to = $this->term('tags', ['hu' => 'Új']);
        $post = $this->post(null, $from, $to);
        $this->em->refresh($from);

        $this->merger->merge($from, $to);

        self::assertSame(['Új'], $this->topicsOf($post), 'no duplicate');
    }

    public function testAFieldOfOneTermIsMovedToo(): void
    {
        $from = $this->term('categories', ['hu' => 'Régi']);
        $to = $this->term('categories', ['hu' => 'Új']);
        $post = $this->post($from);
        $this->em->refresh($from);

        $this->merger->merge($from, $to);

        $this->em->clear();
        self::assertSame('Új', $this->em->find(Post::class, $post->getId())?->getMainCategory()?->getTitle('hu'));
    }

    public function testTheChildrenOfTheTermAreLiftedNotMerged(): void
    {
        $from = $this->term('categories', ['hu' => 'Régi']);
        $child = $this->term('categories', ['hu' => 'Gyerek'], $from);
        $to = $this->term('categories', ['hu' => 'Új']);
        $this->em->refresh($from);
        $this->em->refresh($child);

        $this->merger->merge($from, $to);

        $this->em->clear();
        $kept = $this->em->find(Term::class, $child->getId());
        self::assertNotNull($kept, 'the child is still there');
        self::assertSame(1, $kept->getLevel());
        self::assertTrue($this->terms->verify());
    }

    public function testATermCanBeMergedIntoItsOwnChild(): void
    {
        $from = $this->term('categories', ['hu' => 'Szülő']);
        $to = $this->term('categories', ['hu' => 'Gyerek'], $from);
        $post = $this->post($from);
        $this->em->refresh($from);
        $this->em->refresh($to);

        $this->merger->merge($from, $to);

        $this->em->clear();
        self::assertSame('Gyerek', $this->em->find(Post::class, $post->getId())?->getMainCategory()?->getTitle('hu'));
        self::assertTrue($this->terms->verify());
    }

    public function testWhatCannotBeMergedIsNamed(): void
    {
        $a = $this->term('tags', ['hu' => 'A']);
        $b = $this->term('categories', ['hu' => 'B']);
        $root = $this->terms->getOrCreateRoot('tags');

        self::assertSame(TermMerger::SAME, $this->merger->violation($a, $a));
        self::assertSame(TermMerger::OTHER_TAXONOMY, $this->merger->violation($a, $b));
        self::assertSame(TermMerger::ROOT, $this->merger->violation($a, $root));
        self::assertSame(TermMerger::ROOT, $this->merger->violation($root, $a));
    }

    public function testATermWithChildrenIsNotATargetWhereOnlyLeavesAreAllowed(): void
    {
        // the "related" field of Post takes the leaves of the categories only
        $from = $this->term('categories', ['hu' => 'A']);
        $parent = $this->term('categories', ['hu' => 'Szülő']);
        $this->term('categories', ['hu' => 'Gyerek'], $parent);
        $this->em->refresh($parent);

        self::assertSame(TermMerger::NOT_LEAF, $this->merger->violation($from, $parent));
    }

    public function testAForbiddenMergeThrowsAndChangesNothing(): void
    {
        $a = $this->term('tags', ['hu' => 'A']);
        $post = $this->post(null, $a);

        try {
            $this->merger->merge($a, $a);
            self::fail('it was allowed');
        } catch (InvalidArgumentException) {
            self::assertSame(['A'], $this->topicsOf($post));
        }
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

    /**
     * @return list<string>
     */
    private function topicsOf(Post $post): array
    {
        $this->em->clear();
        $found = $this->em->find(Post::class, $post->getId());
        self::assertInstanceOf(Post::class, $found);

        return array_values(array_map(static fn (Term $t): string => (string) $t->getTitle('hu'), $found->getTopics()->toArray()));
    }

    /**
     * @param list<string> $titles
     *
     * @return list<string>
     */
    private function sorted(array $titles): array
    {
        sort($titles);

        return $titles;
    }
}

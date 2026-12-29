<?php

namespace Hgabka\TaxonomyBundle\Tests\External;

use Hgabka\TaxonomyBundle\Command\PruneCommand;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermAssignment;
use Hgabka\TaxonomyBundle\Prune\TaxonomyPruner;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Document;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversNothing
 */
class PruneTest extends OrmTestCase
{
    public function testTheAssignmentsOfAnEntityThatIsGoneAreFoundAndDeleted(): void
    {
        $this->orphan();

        self::assertSame([Document::class => 1], $this->pruner()->orphanAssignments(false));
        self::assertSame(2, $this->em->getRepository(TermAssignment::class)->count([]), 'only counted');

        self::assertSame([Document::class => 1], $this->pruner()->orphanAssignments(true));
        $this->em->clear();
        self::assertSame(1, $this->em->getRepository(TermAssignment::class)->count([]), 'the one of the entity that is there stays');
        self::assertSame([], $this->pruner()->orphanAssignments(false));
    }

    public function testTheTermsOfATaxonomyThatIsNotConfiguredAreReported(): void
    {
        $this->term('tags', ['hu' => 'Szépség']);
        $this->term('categories', ['hu' => 'Parfüm']);
        $this->term('categories', ['hu' => 'Ékszer']);

        $pruner = $this->pruner(new TaxonomyRegistry(['tags' => []]));

        self::assertSame(['categories' => 2], $pruner->unknownTaxonomies());
        self::assertSame([], $this->pruner()->unknownTaxonomies());
    }

    public function testATaxonomyThatHasTwoRootsIsReported(): void
    {
        $this->terms->getOrCreateRoot('tags');
        $this->em->getConnection()->executeStatement("INSERT INTO hg_taxonomy_term (taxonomy, online, lft, lvl, rgt) VALUES ('tags', 1, 1, 0, 2)");

        self::assertSame(['tags' => 2], $this->pruner()->duplicateRoots());
    }

    public function testTheTermsThatAreDeeperThanTheMaxDepthAreReported(): void
    {
        $a = $this->term('categories', ['hu' => 'A']);
        $b = $this->term('categories', ['hu' => 'B'], $a);
        $this->term('categories', ['hu' => 'C'], $b);

        // categories was unlimited and is a two level tree now
        $pruner = $this->pruner(new TaxonomyRegistry(['categories' => ['max_depth' => 2]]));

        self::assertSame(['categories' => 1], $pruner->tooDeep());
        self::assertSame([], $this->pruner()->tooDeep(), 'unlimited: never too deep');
    }

    public function testTheCommandTellsWhatItDid(): void
    {
        $this->orphan();
        $this->term('categories', ['hu' => 'Parfüm']);
        $tester = new CommandTester(new PruneCommand($this->pruner(new TaxonomyRegistry(['tags' => []]))));

        $tester->execute(['--dry-run' => true]);
        $dry = $tester->getDisplay();
        $tester->execute([]);
        $real = $tester->getDisplay();

        self::assertStringContainsString('1 assignment(s) of entities that are gone would be deleted', $dry);
        self::assertStringContainsString('1 assignment(s) of entities that are gone deleted', $real);
        self::assertStringContainsString('The taxonomy "categories" is not configured', $real);
        self::assertSame(1, $this->em->getRepository(TermAssignment::class)->count([]));
    }

    public function testNothingToDoIsSaid(): void
    {
        $tester = new CommandTester(new PruneCommand($this->pruner()));

        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('No assignment of an entity that is gone', $tester->getDisplay());
        self::assertStringContainsString('Nothing else to report', $tester->getDisplay());
        unset($tester);
        self::assertInstanceOf(Term::class, $this->term('tags', ['hu' => 'X']));
    }

    private function pruner(?TaxonomyRegistry $taxonomies = null): TaxonomyPruner
    {
        return new TaxonomyPruner($this->registry, $this->fields, $taxonomies ?? $this->taxonomies);
    }

    /**
     * A document that is gone from the database behind the back of the entity manager, with its assignment left.
     */
    private function orphan(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $kept = new Document('Marad');
        $gone = new Document('Elmegy');
        $this->em->persist($kept);
        $this->em->persist($gone);
        $this->em->flush();
        $this->assigner->assign($kept, 'tags', [$beauty]);
        $this->assigner->assign($gone, 'tags', [$beauty]);
        $this->em->flush();

        $this->em->getConnection()->executeStatement('DELETE FROM fx_document WHERE id = ?', [$gone->getId()]);
    }
}

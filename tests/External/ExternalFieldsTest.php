<?php

namespace Hgabka\TaxonomyBundle\Tests\External;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermAssignment;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Query\TermQueryHelper;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Taxonomy\TermScope;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Document;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * The terms of an entity that has no term property of its own (an entity of another bundle): TermAssignment rows.
 *
 * @coversNothing
 */
class ExternalFieldsTest extends OrmTestCase
{
    public function testTheExternalFieldsAreFieldsOfTheEntity(): void
    {
        $fields = $this->fields->getFields(Document::class);

        self::assertSame(['tags', 'category'], array_keys($fields));
        self::assertTrue($fields['tags']->external);
        self::assertTrue($fields['tags']->multiple);
        self::assertSame(3, $fields['tags']->max);
        self::assertTrue($fields['tags']->allowCreate);
        self::assertFalse($fields['category']->multiple);
        self::assertTrue($this->fields->isExternalTarget(Document::class));
        self::assertTrue($this->fields->hasFields(Document::class));
    }

    public function testAnEntityThatIsSavedGetsItsTermsRightAway(): void
    {
        $document = $this->document();
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);

        $this->assigner->assign($document, 'tags', [$hair, $beauty]);
        $this->em->flush();

        self::assertSame(['Szépség', 'Haj'], $this->titles($this->assigner->get($document, 'tags')), 'in the order of the tree');
    }

    public function testTheTermsAreSetNotAdded(): void
    {
        $document = $this->document();
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $skin = $this->term('tags', ['hu' => 'Bőr']);
        $this->assigner->assign($document, 'tags', [$beauty, $hair]);
        $this->em->flush();

        $this->assigner->assign($document, 'tags', [$hair, $skin]);
        $this->em->flush();

        self::assertSame(['Haj', 'Bőr'], $this->titles($this->assigner->get($document, 'tags')));
        self::assertSame(2, $this->em->getRepository(TermAssignment::class)->count([]), 'the term that stayed was not made again');
    }

    public function testTheFieldsOfAnEntityAreApart(): void
    {
        $document = $this->document();
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $this->assigner->assign($document, 'tags', [$beauty]);
        $this->assigner->assign($document, 'category', [$perfume]);
        $other = $this->document('Másik');
        $this->em->flush();

        self::assertSame(['Szépség'], $this->titles($this->assigner->get($document, 'tags')));
        self::assertSame(['Parfüm'], $this->titles($this->assigner->get($document, 'category')));
        self::assertSame([], $this->assigner->get($other, 'tags'), 'another entity of the same class has none');
    }

    public function testAnEntityThatIsNotSavedYetGetsItsTermsWhenItIs(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $document = new Document('Új');
        $this->em->persist($document);
        $this->assigner->assign($document, 'tags', [$beauty]);
        self::assertSame(['Szépség'], $this->titles($this->assigner->get($document, 'tags')), 'it knows its terms before it is saved');
        self::assertTrue($this->assigner->hasPending());

        $this->em->flush();

        self::assertFalse($this->assigner->hasPending());
        self::assertNotNull($document->getId());
        $this->em->clear();
        $found = $this->em->find(Document::class, $document->getId());
        self::assertInstanceOf(Document::class, $found);
        self::assertSame(['Szépség'], $this->titles($this->assigner->get($found, 'tags')), 'the rows were made after the flush');
    }

    public function testADeletedEntityTakesItsTermsWithIt(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $document = $this->document();
        $other = $this->document('Marad');
        $this->assigner->assign($document, 'tags', [$beauty]);
        $this->assigner->assign($other, 'tags', [$beauty]);
        $this->em->flush();
        self::assertSame(2, $this->em->getRepository(TermAssignment::class)->count([]));

        $this->em->remove($document);
        $this->em->flush();

        self::assertSame(1, $this->em->getRepository(TermAssignment::class)->count([]), 'only the one of the other entity is left');
        self::assertSame(['Szépség'], $this->titles($this->assigner->get($other, 'tags')));
    }

    public function testADeletedTermTakesItsAssignmentsWithItByTheKey(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $document = $this->document();
        $this->assigner->assign($document, 'tags', [$beauty]);
        $this->em->flush();
        $this->em->refresh($beauty);

        $this->terms->delete($beauty);

        self::assertSame([], $this->assigner->get($document, 'tags'));
        self::assertSame(0, $this->em->getRepository(TermAssignment::class)->count([]));
    }

    public function testTheTermsOfAnExternalFieldAreFound(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $document = $this->document();
        $this->assigner->assign($document, 'tags', [$beauty]);
        $this->assigner->assign($document, 'category', [$women]);
        $this->em->flush();
        $this->em->refresh($women);
        $resolver = new TermResolver($this->terms, $this->fields, $this->registry, $this->assigner);

        self::assertSame(['Szépség'], $this->titles($resolver->termsOf($document, 'tags', 'hu')));
        self::assertSame(['Női'], $this->titles($resolver->termsOf($document, 'category', 'hu')), 'a field of one term: one term');
        self::assertSame(['Parfüm', 'Női'], $this->titles($resolver->effectiveTermsOf($document, 'category', 'hu')));
        self::assertTrue($resolver->isMultiple($document, 'tags'));
        self::assertFalse($resolver->isMultiple($document, 'category'));
    }

    public function testTheEntitiesOfATermAreFilteredLikeTheOthers(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $one = $this->document('Egy');
        $two = $this->document('Kettő');
        $three = $this->document('Három');
        $this->assigner->assign($one, 'tags', [$beauty, $hair]);
        $this->assigner->assign($two, 'tags', [$hair]);
        $this->assigner->assign($one, 'category', [$women]);
        $this->assigner->assign($three, 'category', [$perfume]);
        $this->em->flush();
        $this->em->refresh($perfume);
        $helper = new TermQueryHelper($this->fields, $this->terms, $this->registry);
        $documents = fn () => $this->em->createQueryBuilder()->select('d')->from(Document::class, 'd')->orderBy('d.title');
        $titles = static fn ($qb): array => array_map(static fn (Document $d): string => $d->title, $qb->getQuery()->getResult());

        self::assertSame(['Egy', 'Kettő'], $titles($helper->filterByTerm($documents(), 'd', 'tags', $hair)));
        self::assertSame(['Egy'], $titles($helper->filterByTerm($documents(), 'd', 'tags', $beauty)));
        self::assertSame(['Egy', 'Három'], $titles($helper->filterByTerm($documents(), 'd', 'category', $perfume)), 'the subterm is in the term above');
        self::assertSame(['Három'], $titles($helper->filterByTerm($documents(), 'd', 'category', $perfume, TermScope::Exact)));
        self::assertSame(2, $helper->count($hair, Document::class, 'tags'));
    }

    public function testTheUsesAreCounted(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $this->assigner->assign($this->document('Egy'), 'tags', [$beauty, $hair]);
        $this->assigner->assign($this->document('Kettő'), 'tags', [$beauty]);
        $this->em->flush();

        $usages = $this->usage->usages($beauty);
        self::assertCount(1, $usages);
        self::assertSame(Document::class, $usages[0]->class);
        self::assertSame('tags', $usages[0]->field);
        self::assertSame(2, $usages[0]->count);
        self::assertSame([$beauty->getId() => 2, $hair->getId() => 1], $this->usage->countAll('tags'));
    }

    public function testAMergeMovesTheExternalUsesToo(): void
    {
        $old = $this->term('tags', ['hu' => 'Régi']);
        $new = $this->term('tags', ['hu' => 'Új']);
        $one = $this->document('Egy');
        $both = $this->document('Mindkettő');
        $this->assigner->assign($one, 'tags', [$old]);
        $this->assigner->assign($both, 'tags', [$old, $new]);
        $this->em->flush();
        $this->em->refresh($old);

        $moved = $this->merger->merge($old, $new);

        self::assertSame(2, $moved);
        self::assertSame(['Új'], $this->titles($this->assigner->get($one, 'tags')));
        self::assertSame(['Új'], $this->titles($this->assigner->get($both, 'tags')), 'no duplicate');
    }

    public function testABadExternalFieldIsNamed(): void
    {
        $fields = new TermFieldMetadataProvider($this->registry, $this->taxonomies, [
            ['target' => Document::class, 'field' => 'tags', 'taxonomy' => 'nothing'],
            ['target' => 'App\\Nothing', 'field' => 'tags', 'taxonomy' => 'tags'],
            ['target' => Document::class, 'field' => 'one', 'taxonomy' => 'tags', 'multiple' => false, 'max' => 2],
            ['target' => Document::class, 'field' => 'good', 'taxonomy' => 'tags'],
            ['target' => Document::class, 'field' => 'good', 'taxonomy' => 'tags'],
        ]);

        $problems = implode("\n", $fields->problems());
        self::assertStringContainsString('the taxonomy "nothing" of the external field is not configured', $problems);
        self::assertStringContainsString('App\\Nothing::tags: the entity of the external field does not exist', $problems);
        self::assertStringContainsString('the max of the external field is for a field of many terms', $problems);
        self::assertStringContainsString('the external field is given twice', $problems);

        $this->expectException(InvalidTermFieldException::class);
        $fields->getFields(Document::class);
    }

    private function document(string $title = 'Doc'): Document
    {
        $document = new Document($title);
        $this->em->persist($document);
        $this->em->flush();

        return $document;
    }

    /**
     * @param list<Term> $terms
     *
     * @return list<string>
     */
    private function titles(array $terms): array
    {
        return array_map(static fn (Term $t): string => (string) $t->getTitle('hu'), $terms);
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Tests\Taxonomy;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Taxonomy\TermDepthRule;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TermDepthRuleTest extends OrmTestCase
{
    private TermDepthRule $rule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rule = new TermDepthRule($this->taxonomies, $this->terms);
    }

    public function testATermUnderAParentOfTheSameTaxonomyIsFine(): void
    {
        $parent = $this->term('categories', ['hu' => 'Parfüm']);
        $term = $this->term('categories', ['hu' => 'Ékszer']);

        self::assertNull($this->rule->violation($this->fresh($term), $this->fresh($parent)));
    }

    public function testAParentOfAnotherTaxonomyIsRefused(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $parent = $this->term('categories', ['hu' => 'Parfüm']);

        $violation = $this->rule->violation($this->fresh($term), $this->fresh($parent));

        self::assertSame(TermDepthRule::OTHER_TAXONOMY, $violation['message'] ?? null);
        self::assertSame('tags', $violation['parameters']['{{ taxonomy }}'] ?? null);
    }

    public function testATermCannotGoIntoItselfOrItsDescendants(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $virag = $this->term('categories', ['hu' => 'Virágos'], $noi);
        foreach ([$parfum, $noi, $virag] as $term) {
            $this->em->refresh($term);
        }

        self::assertSame(TermDepthRule::INTO_ITSELF, $this->rule->violation($parfum, $parfum)['message'] ?? null);
        self::assertSame(TermDepthRule::INTO_ITSELF, $this->rule->violation($parfum, $noi)['message'] ?? null);
        self::assertSame(TermDepthRule::INTO_ITSELF, $this->rule->violation($parfum, $virag)['message'] ?? null);
        self::assertNull($this->rule->violation($virag, $parfum), 'a term may go up');
    }

    public function testAFlatListCannotHaveChildren(): void
    {
        $parent = $this->term('tags', ['hu' => 'Egy']);
        $term = $this->term('tags', ['hu' => 'Kettő']);

        $violation = $this->rule->violation($this->fresh($term), $this->fresh($parent));

        self::assertSame(TermDepthRule::TOO_DEEP, $violation['message'] ?? null);
        self::assertSame('1', $violation['parameters']['{{ max }}'] ?? null);
    }

    public function testATwoLevelTreeAllowsOneLevelOfChildren(): void
    {
        $top = $this->term('sections', ['hu' => 'Blog']);
        $child = $this->term('sections', ['hu' => 'Hírek'], $top);
        $other = $this->term('sections', ['hu' => 'Archívum']);
        foreach ([$top, $child, $other] as $term) {
            $this->em->refresh($term);
        }

        self::assertNull($this->rule->violation($other, $top), 'a child of a top term is on level 2');
        self::assertSame(TermDepthRule::TOO_DEEP, $this->rule->violation($other, $child)['message'] ?? null, 'a grandchild is on level 3');
    }

    public function testTheSubtreeOfAMovedTermCounts(): void
    {
        $top = $this->term('sections', ['hu' => 'Blog']);
        $moved = $this->term('sections', ['hu' => 'Hírek']);
        $this->term('sections', ['hu' => 'Régi hírek'], $moved);
        $target = $this->term('sections', ['hu' => 'Archívum']);
        foreach ([$top, $moved, $target] as $term) {
            $this->em->refresh($term);
        }

        // $moved is a top term with a child: under another top term its child would be on level 3
        self::assertSame(TermDepthRule::TOO_DEEP, $this->rule->violation($moved, $target)['message'] ?? null);
        self::assertSame(1, $this->terms->getSubtreeHeight($moved));
    }

    public function testAnUnlimitedTreeHasNoLimit(): void
    {
        $a = $this->term('categories', ['hu' => 'A']);
        $b = $this->term('categories', ['hu' => 'B'], $a);
        $c = $this->term('categories', ['hu' => 'C'], $b);
        $d = $this->term('categories', ['hu' => 'D'], $c);
        $other = $this->term('categories', ['hu' => 'Más']);
        foreach ([$a, $d, $other] as $term) {
            $this->em->refresh($term);
        }

        self::assertNull($this->rule->violation($other, $d));
        self::assertNull($this->rule->violation($a, $other));
    }

    public function testANewTermHasNoSubtree(): void
    {
        $top = $this->term('sections', ['hu' => 'Blog']);
        $this->em->refresh($top);
        $new = new Term('sections');
        $new->setTitle('Új', 'hu');

        self::assertNull($this->rule->violation($new, $top));
        self::assertSame(0, $this->terms->getSubtreeHeight($new));
    }

    private function fresh(Term $term): Term
    {
        $this->em->refresh($term);

        return $term;
    }
}

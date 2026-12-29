<?php

namespace Hgabka\TaxonomyBundle\Tests\Form;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Form\Type\TermParentType;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * @coversNothing
 */
class TermParentTypeTest extends OrmTestCase
{
    private FormFactoryInterface $forms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->forms = Forms::createFormFactoryBuilder()
            ->addExtension(new DoctrineOrmExtension($this->registry))
            ->addType(new TermParentType($this->taxonomies, new IdentityTranslator()))
            ->getFormFactory()
        ;
    }

    public function testTheRootIsTheTopLevelAndTheTermsOfTheTaxonomyAreTheOthers(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->term('tags', ['hu' => 'Más taxonómia']);
        $new = new Term('categories');

        self::assertSame(['hg_taxonomy.label.top_level', '- Parfüm', '-- Női'], $this->parentsOf($new), 'the terms are below the top level, a level is a dash');
    }

    public function testATermCannotBeItsOwnParentOrUnderItsDescendants(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->term('categories', ['hu' => 'Virágos'], $noi);
        $ekszer = $this->term('categories', ['hu' => 'Ékszer']);
        foreach ([$parfum, $noi, $ekszer] as $term) {
            $this->em->refresh($term);
        }

        self::assertSame(['hg_taxonomy.label.top_level', '- Ékszer'], $this->parentsOf($parfum), 'not Parfüm and not what is below it');
        self::assertSame(['hg_taxonomy.label.top_level', '- Parfüm', '- Ékszer'], $this->parentsOf($noi));
    }

    public function testAParentMustNotPutTheTermTooDeep(): void
    {
        $top = $this->term('sections', ['hu' => 'Blog']);
        $child = $this->term('sections', ['hu' => 'Hírek'], $top);
        $other = $this->term('sections', ['hu' => 'Archívum']);
        $this->term('sections', ['hu' => 'Régi'], $other);
        foreach ([$top, $child, $other] as $term) {
            $this->em->refresh($term);
        }

        // a two level tree: a top term goes under nothing (the root only), a term without children under a top term
        self::assertSame(['hg_taxonomy.label.top_level'], $this->parentsOf($other), 'it has a child: under a top term the child would be on level 3');
        self::assertSame(['hg_taxonomy.label.top_level', '- Blog', '- Archívum'], $this->parentsOf($child));
        self::assertSame(['hg_taxonomy.label.top_level', '- Blog', '- Archívum'], $this->parentsOf(new Term('sections')), 'a new term');
    }

    public function testTheTermOptionIsNeeded(): void
    {
        $this->expectException(\Symfony\Component\OptionsResolver\Exception\MissingOptionsException::class);

        $this->forms->create(TermParentType::class);
    }

    /**
     * @return list<string> the labels of the parents the term may have
     */
    private function parentsOf(Term $term): array
    {
        $view = $this->forms->create(TermParentType::class, null, ['term' => $term])->createView();

        return array_map(static fn ($choice): string => $choice->label, array_values($view->vars['choices']));
    }
}

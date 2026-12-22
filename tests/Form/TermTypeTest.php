<?php

namespace Hgabka\TaxonomyBundle\Tests\Form;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Form\Type\TermType;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Component\Form\Exception\InvalidConfigurationException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\Translation\IdentityTranslator;

class TermTypeTest extends OrmTestCase
{
    private FormFactoryInterface $forms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->forms = Forms::createFormFactoryBuilder()
            ->addExtension(new DoctrineOrmExtension($this->registry))
            ->addType(new TermType($this->taxonomies, new IdentityTranslator()))
            ->getFormFactory()
        ;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function form(array $options, mixed $data = null): FormInterface
    {
        return $this->forms->create(TermType::class, $data, $options);
    }

    /**
     * @return list<string> the labels of the options
     */
    private function labels(FormView $view): array
    {
        return array_map(static fn ($choice): string => $choice->label, array_values($view->vars['choices']));
    }

    public function testOnlyTheTermsOfTheTaxonomyAreChoicesInTheOrderOfTheTree(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->term('categories', ['hu' => 'Férfi'], $parfum);
        $this->term('categories', ['hu' => 'Ékszer']);
        $this->term('tags', ['hu' => 'Más taxonómia']);

        $view = $this->form(['taxonomy' => 'categories'])->createView();

        self::assertSame(['Parfüm', '- Női', '- Férfi', 'Ékszer'], $this->labels($view), 'the root of the tree and the other taxonomies are not in the list');
    }

    public function testAnOfflineTermIsThereMarked(): void
    {
        $parent = $this->term('categories', ['hu' => 'Rejtett'], null, false);
        $this->term('categories', ['hu' => 'Gyerek'], $parent);
        $this->term('categories', ['hu' => 'Látszik']);

        $view = $this->form(['taxonomy' => 'categories'])->createView();

        self::assertSame(['Rejtett (hg_taxonomy.term.offline)', '- Gyerek (hg_taxonomy.term.offline)', 'Látszik'], $this->labels($view), 'the editor sees them, a term below an offline one is offline too');
    }

    public function testTheTermsThatHaveChildrenCanBeLockedWhenOnlyLeavesAreAllowed(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->em->refresh($parfum);

        $locked = array_values($this->form(['taxonomy' => 'categories', 'only_leaves' => true])->createView()->vars['choices']);
        $free = array_values($this->form(['taxonomy' => 'categories'])->createView()->vars['choices']);

        self::assertSame('disabled', $locked[0]->attr['disabled'], 'it has children');
        self::assertArrayNotHasKey('disabled', $locked[1]->attr);
        self::assertArrayNotHasKey('disabled', $free[0]->attr, 'by default every term can be chosen');
    }

    public function testTheViewTellsTheSonataSelectWhatToDo(): void
    {
        $this->term('tags', ['hu' => 'Szépség']);

        $view = $this->form(['taxonomy' => 'tags', 'multiple' => true, 'max' => 3, 'required' => false])->createView();

        self::assertSame('3', $view->vars['attr']['data-sonata-select2-maximumSelectionLength']);
        self::assertSame('true', $view->vars['attr']['data-sonata-select2-allow-clear']);
        self::assertArrayNotHasKey('data-sonata-select2', $view->vars['attr'], 'the Sonata admin makes the Select2, there is no script of the bundle');
        self::assertTrue($view->vars['multiple']);
    }

    public function testARequiredFieldCannotBeCleared(): void
    {
        $view = $this->form(['taxonomy' => 'tags', 'required' => true])->createView();

        self::assertSame('false', $view->vars['attr']['data-sonata-select2-allow-clear']);
    }

    public function testNoMaxMeansNoLimitAttribute(): void
    {
        $view = $this->form(['taxonomy' => 'tags', 'multiple' => true])->createView();

        self::assertArrayNotHasKey('data-sonata-select2-maximumSelectionLength', $view->vars['attr']);
    }

    public function testAnEmptyTaxonomyTellsItInTheHelp(): void
    {
        $view = $this->form(['taxonomy' => 'tags'])->createView();

        self::assertSame('hg_taxonomy.form.empty', $view->vars['help']);
    }

    public function testOneTermIsSubmitted(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $form = $this->form(['taxonomy' => 'tags', 'required' => false]);

        $form->submit((string) $term->getId());

        self::assertTrue($form->isSynchronized());
        self::assertSame($term, $form->getData());
    }

    public function testManyTermsAreSubmitted(): void
    {
        $a = $this->term('tags', ['hu' => 'A']);
        $b = $this->term('tags', ['hu' => 'B']);
        $this->term('tags', ['hu' => 'C']);
        $form = $this->form(['taxonomy' => 'tags', 'multiple' => true]);

        $form->submit([(string) $a->getId(), (string) $b->getId()]);

        self::assertTrue($form->isSynchronized());
        self::assertEqualsCanonicalizing([$a, $b], array_values($form->getData()->toArray() ?? []));
    }

    public function testATermOfAnotherTaxonomyIsNotAChoice(): void
    {
        $other = $this->term('categories', ['hu' => 'Máshonnan']);
        $form = $this->form(['taxonomy' => 'tags', 'required' => false]);

        $form->submit((string) $other->getId());

        self::assertFalse($form->isSynchronized(), 'it is not in the list of the taxonomy');
        self::assertNull($form->getData());
    }

    public function testAnUnknownTaxonomyIsRefused(): void
    {
        $this->expectException(UnknownTaxonomyException::class);

        $this->form(['taxonomy' => 'nothing']);
    }

    public function testALimitOnAFieldOfOneTermIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->form(['taxonomy' => 'tags', 'max' => 2]);
    }

    public function testTheTermWithoutTheTaxonomyOptionIsRefused(): void
    {
        $this->expectException(\Symfony\Component\OptionsResolver\Exception\MissingOptionsException::class);

        $this->forms->create(TermType::class);
    }

    public function testTheTermsAreTheEntityOfTheBundle(): void
    {
        $form = $this->form(['taxonomy' => 'tags']);

        self::assertSame(Term::class, $form->getConfig()->getOption('class'));
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Tests\Form;

use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Form\TermFieldFormHelper;
use Hgabka\TaxonomyBundle\Form\Type\TermType;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Builder\FormContractorInterface;
use Sonata\AdminBundle\Translator\LabelTranslatorStrategyInterface;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\IdentityTranslator;

class TermFieldFormHelperTest extends OrmTestCase
{
    private function helper(): TermFieldFormHelper
    {
        return new TermFieldFormHelper($this->fields);
    }

    public function testASingleFieldIsOneTermOfItsTaxonomy(): void
    {
        $options = $this->helper()->options(Post::class, 'mainCategory');

        self::assertSame(['taxonomy' => 'categories', 'multiple' => false, 'max' => null, 'only_leaves' => false, 'required' => false], $options);
    }

    public function testAFieldOfManyTermsHasItsLimit(): void
    {
        $options = $this->helper()->options(Post::class, 'topics');

        self::assertSame('tags', $options['taxonomy']);
        self::assertTrue($options['multiple']);
        self::assertSame(3, $options['max']);
    }

    public function testTheLeavesOnlyComeFromTheField(): void
    {
        self::assertTrue($this->helper()->options(Post::class, 'related')['only_leaves']);
    }

    public function testWhatIsGivenOverridesTheOptionsOfTheField(): void
    {
        $options = $this->helper()->options(Post::class, 'topics', ['required' => true, 'max' => 5, 'label' => 'Tags']);

        self::assertTrue($options['required']);
        self::assertSame(5, $options['max']);
        self::assertSame('Tags', $options['label']);
        self::assertSame('tags', $options['taxonomy'], 'the rest stays');
    }

    public function testAPropertyWithoutATermFieldIsRefused(): void
    {
        $this->expectException(InvalidTermFieldException::class);

        $this->helper()->options(Post::class, 'title');
    }

    public function testTheFieldIsAddedToTheFormOfTheAdminAsATermType(): void
    {
        $admin = $this->createStub(AdminInterface::class);
        $admin->method('getClass')->willReturn(Post::class);
        $admin->method('createFieldDescription')->willReturn($this->createStub(FieldDescriptionInterface::class));
        $admin->method('getLabelTranslatorStrategy')->willReturn($this->createStub(LabelTranslatorStrategyInterface::class));
        $contractor = $this->createStub(FormContractorInterface::class);
        $contractor->method('getDefaultOptions')->willReturn([]);
        $builder = Forms::createFormFactoryBuilder()
            ->addExtension(new DoctrineOrmExtension($this->registry))
            ->addType(new TermType($this->taxonomies, new IdentityTranslator()))
            // the Sonata admin has a form extension that knows the option the form mapper adds
            ->addTypeExtension(new class extends AbstractTypeExtension {
                public static function getExtendedTypes(): iterable
                {
                    return [FormType::class];
                }

                public function configureOptions(OptionsResolver $resolver): void
                {
                    $resolver->setDefined(['label_render']);
                }
            })
            ->getFormFactory()
            ->createBuilder()
        ;
        $form = new FormMapper($contractor, $builder, $admin);

        $returned = $this->helper()->add($form, 'topics', ['label' => 'Topics']);

        self::assertSame($form, $returned);
        self::assertTrue($builder->has('topics'));
        $config = $builder->get('topics');
        self::assertSame(TermType::class, $config->getType()->getInnerType()::class);
        self::assertSame('tags', $config->getOption('taxonomy'));
        self::assertTrue($config->getOption('multiple'));
        self::assertSame(3, $config->getOption('max'));
    }
}

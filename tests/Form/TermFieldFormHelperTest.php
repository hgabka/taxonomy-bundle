<?php

namespace Hgabka\TaxonomyBundle\Tests\Form;

use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Form\TermFieldFormHelper;
use Hgabka\TaxonomyBundle\Form\Type\TermType;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Tests\Support\RoleChecker;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\Builder\FormContractorInterface;
use Sonata\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Security\Handler\SecurityHandlerInterface;
use Sonata\AdminBundle\Translator\LabelTranslatorStrategyInterface;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * @coversNothing
 */
class TermFieldFormHelperTest extends OrmTestCase
{
    public function testASingleFieldIsOneTermOfItsTaxonomy(): void
    {
        $options = $this->helper()->options(Post::class, 'mainCategory');

        self::assertSame(['taxonomy' => 'categories', 'multiple' => false, 'max' => null, 'only_leaves' => false, 'allow_create' => false, 'required' => false], $options);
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
            ->addType(new TermType($this->taxonomies, new IdentityTranslator(), $this->creator))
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

    public function testNewTermsAreAllowedWhereTheFieldSaysSo(): void
    {
        $helper = $this->helper();

        self::assertTrue($helper->options(Post::class, 'topics')['allow_create'], 'the field says yes');
        self::assertFalse($helper->options(Post::class, 'mainCategory')['allow_create'], 'the field says nothing, the taxonomy says no');
    }

    public function testNewTermsAreAllowedWhereTheTaxonomySaysSo(): void
    {
        $this->taxonomies = new TaxonomyRegistry(['tags' => ['allow_create' => true], 'categories' => ['max_depth' => null, 'allow_create' => true], 'sections' => ['max_depth' => 2]]);
        $this->fields = new TermFieldMetadataProvider($this->registry, $this->taxonomies);
        $helper = $this->helper();

        self::assertTrue($helper->options(Post::class, 'mainCategory')['allow_create']);
    }

    public function testTheUserNeedsTheCreateRightOfTheAdminOfTheTerms(): void
    {
        self::assertFalse($this->helper([], false)->options(Post::class, 'topics')['allow_create']);
    }

    public function testTheUserNeedsTheRoleOfTheTaxonomy(): void
    {
        $this->taxonomies = new TaxonomyRegistry(['tags' => ['role' => 'ROLE_TAGS'], 'categories' => ['max_depth' => null], 'sections' => ['max_depth' => 2]]);
        $this->fields = new TermFieldMetadataProvider($this->registry, $this->taxonomies);

        self::assertFalse($this->helper([])->options(Post::class, 'topics')['allow_create']);
        self::assertTrue($this->helper(['ROLE_TAGS'])->options(Post::class, 'topics')['allow_create']);
    }

    public function testWhatIsGivenOverridesTheNewTermsToo(): void
    {
        self::assertFalse($this->helper()->options(Post::class, 'topics', ['allow_create' => false])['allow_create']);
    }

    /**
     * @param list<string> $roles     the roles of the user
     * @param bool         $mayCreate does the admin of the terms let the user create
     */
    private function helper(array $roles = [], bool $mayCreate = true): TermFieldFormHelper
    {
        $security = $this->createStub(SecurityHandlerInterface::class);
        $security->method('isGranted')->willReturn($mayCreate);
        $admin = new TermAdmin();
        $admin->setSecurityHandler($security);

        return new TermFieldFormHelper($this->fields, $this->taxonomies, new TaxonomyAccess(new RoleChecker($roles), $this->taxonomies), $admin);
    }
}

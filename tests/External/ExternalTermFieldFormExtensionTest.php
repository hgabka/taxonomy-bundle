<?php

namespace Hgabka\TaxonomyBundle\Tests\External;

use Doctrine\Common\Collections\Collection;
use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Form\ExternalTermFieldFormExtension;
use Hgabka\TaxonomyBundle\Form\TermFieldFormHelper;
use Hgabka\TaxonomyBundle\Form\Type\TermType;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Document;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\DocumentHelper;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\DocumentHelperType;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\DocumentType;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Tests\Support\RoleChecker;
use Sonata\AdminBundle\Security\Handler\SecurityHandlerInterface;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * @coversNothing
 */
class ExternalTermFieldFormExtensionTest extends OrmTestCase
{
    private FormFactoryInterface $forms;

    protected function setUp(): void
    {
        parent::setUp();

        $security = $this->createStub(SecurityHandlerInterface::class);
        $security->method('isGranted')->willReturn(true);
        $admin = new TermAdmin();
        $admin->setSecurityHandler($security);
        $helper = new TermFieldFormHelper($this->fields, $this->taxonomies, new TaxonomyAccess(new RoleChecker([]), $this->taxonomies), $admin);

        $this->forms = Forms::createFormFactoryBuilder()
            ->addExtension(new DoctrineOrmExtension($this->registry))
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addType(new TermType($this->taxonomies, new IdentityTranslator(), $this->creator))
            ->addType(new DocumentType())
            ->addType(new DocumentHelperType())
            ->addTypeExtension(new ExternalTermFieldFormExtension($this->fields, $this->assigner, $helper, [DocumentType::class => [[Document::class, 'tags', null], [Document::class, 'category', null]], DocumentHelperType::class => [[Document::class, 'tags', 'getDocument']]]))
            ->getFormFactory()
        ;
    }

    public function testTheFormGetsTheExternalFields(): void
    {
        $form = $this->forms->create(DocumentType::class, new Document('Egy'));

        self::assertTrue($form->has('title'));
        self::assertTrue($form->has('tags'));
        self::assertTrue($form->has('category'));
        self::assertFalse($form->get('tags')->getConfig()->getMapped(), 'it is not a property of the entity');
        self::assertTrue($form->get('tags')->getConfig()->getOption('multiple'));
        self::assertSame(3, $form->get('tags')->getConfig()->getOption('max'));
        self::assertFalse($form->get('category')->getConfig()->getOption('multiple'));
    }

    public function testAFormOfAnotherTypeGetsNothing(): void
    {
        $form = $this->forms->createBuilder(TermType::class, null, ['taxonomy' => 'tags'])->getForm();

        self::assertCount(0, $form);
    }

    public function testTheFieldsAreFilledFromTheTermsOfTheEntity(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $document = new Document('Egy');
        $this->em->persist($document);
        $this->em->flush();
        $this->assigner->assign($document, 'tags', [$beauty]);
        $this->assigner->assign($document, 'category', [$perfume]);
        $this->em->flush();

        $form = $this->forms->create(DocumentType::class, $document);

        $tags = $form->get('tags')->getData();
        self::assertInstanceOf(Collection::class, $tags);
        self::assertSame(['Szépség'], $this->titles($tags->toArray()));
        self::assertSame($perfume, $form->get('category')->getData());
    }

    public function testTheTermsAreSetOnTheEntityWhenTheFormIsSubmitted(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $hair = $this->term('tags', ['hu' => 'Haj']);
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $document = new Document('Egy');
        $this->em->persist($document);
        $this->em->flush();
        $form = $this->forms->create(DocumentType::class, $document);

        $form->submit(['title' => 'Egy', 'tags' => ['t:' . $beauty->getId(), 't:' . $hair->getId()], 'category' => (string) $perfume->getId()]);
        $this->em->flush();

        self::assertTrue($form->isValid());
        self::assertSame(['Szépség', 'Haj'], $this->titles($this->assigner->get($document, 'tags')));
        self::assertSame(['Parfüm'], $this->titles($this->assigner->get($document, 'category')));
    }

    public function testAnEntityThatIsNewIsSavedWithItsTerms(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $document = new Document('Új');
        $form = $this->forms->create(DocumentType::class, $document);

        $form->submit(['title' => 'Új', 'tags' => ['t:' . $beauty->getId()]]);
        $this->em->persist($document);
        $this->em->flush();

        self::assertNotNull($document->getId());
        $this->em->clear();
        $found = $this->em->find(Document::class, $document->getId());
        self::assertInstanceOf(Document::class, $found);
        self::assertSame(['Szépség'], $this->titles($this->assigner->get($found, 'tags')));
    }

    public function testTheLimitOfTheFieldIsKept(): void
    {
        $terms = array_map(fn (string $title): Term => $this->term('tags', ['hu' => $title]), ['A', 'B', 'C', 'D']);
        $document = new Document('Egy');
        $this->em->persist($document);
        $this->em->flush();
        $form = $this->forms->create(DocumentType::class, $document);

        $form->submit(['title' => 'Egy', 'tags' => array_map(static fn (Term $t): string => 't:' . $t->getId(), $terms)]);

        self::assertFalse($form->isValid(), 'four tags in a field that takes three');
        self::assertCount(1, $form->get('tags')->getErrors());
    }

    public function testATermIsTypedInWhereTheFieldAllowsIt(): void
    {
        $document = new Document('Egy');
        $this->em->persist($document);
        $this->em->flush();
        $form = $this->forms->create(DocumentType::class, $document);

        $form->submit(['title' => 'Egy', 'tags' => ['Új címke']]);
        $this->em->flush();

        self::assertTrue($form->isValid());
        self::assertSame(['Új címke'], $this->titles($this->assigner->get($document, 'tags')));
        self::assertSame('uj-cimke', $this->assigner->get($document, 'tags')[0]->getSlug('hu'));
    }

    public function testTheEntityBehindAHelperObjectGetsItsTerms(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $document = new Document('Egy');
        $this->em->persist($document);
        $this->em->flush();
        $this->assigner->assign($document, 'tags', [$beauty]);
        $this->em->flush();
        $form = $this->forms->create(DocumentHelperType::class, new DocumentHelper($document));

        $tags = $form->get('tags')->getData();
        self::assertInstanceOf(Collection::class, $tags);
        self::assertSame(['Szépség'], $this->titles($tags->toArray()), 'the form is filled from the entity in the helper');

        $hair = $this->term('tags', ['hu' => 'Haj']);
        $form->submit(['title' => 'Egy', 'tags' => ['t:' . $hair->getId()]]);
        $this->em->flush();

        self::assertSame(['Haj'], $this->titles($this->assigner->get($document, 'tags')));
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

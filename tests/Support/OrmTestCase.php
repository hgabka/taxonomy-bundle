<?php

namespace Hgabka\TaxonomyBundle\Tests\Support;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Gedmo\Tree\TreeListener;
use Hgabka\Doctrine\Translatable\EventListener\TranslatableListener;
use Hgabka\Doctrine\Translatable\Mapping\Driver\AttributeDriver;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\EventListener\TermAssignmentListener;
use Hgabka\TaxonomyBundle\EventListener\TermDefinitionListener;
use Hgabka\TaxonomyBundle\EventListener\TermSlugListener;
use Hgabka\TaxonomyBundle\External\TermAssigner;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Document;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Slug\TermSlugger;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TermCreator;
use Hgabka\TaxonomyBundle\Usage\TermMerger;
use Hgabka\TaxonomyBundle\Usage\TermUsageCounter;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Metadata\MetadataFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A test on a real database: SQLite in memory, the schema made from the entities of the bundle, with the listeners of
 * the nested tree (Gedmo) and of the translations that a project has.
 */
abstract class OrmTestCase extends TestCase
{
    protected EntityManager $em;

    protected TermRepository $terms;

    protected TermSlugger $slugger;

    protected TaxonomyRegistry $taxonomies;

    protected TermFieldMetadataProvider $fields;

    protected ManagerRegistry $registry;

    protected TermCreator $creator;

    protected TermAssigner $assigner;

    protected TermUsageCounter $usage;

    protected TermMerger $merger;

    protected RequestStack $requests;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('The pdo_sqlite extension is needed.');
        }

        $config = ORMSetup::createAttributeMetadataConfig($this->entityPaths(), true);
        $config->enableNativeLazyObjects(true);
        $config->setRepositoryFactory(new TestRepositoryFactory(fn (): TermRepository => $this->terms));

        $events = new EventManager();
        $events->addEventSubscriber(new TreeListener());
        $translatable = new TranslatableListener(new MetadataFactory(new AttributeDriver()));
        $events->addEventListener([Events::loadClassMetadata, Events::postLoad], $translatable);

        $this->em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config, $events);
        new SchemaTool($this->em)->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        // like MySQL: the foreign keys count (the translations of a deleted term go with it by the cascade of the key)
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');

        $this->registry = $registry = $this->createStub(ManagerRegistry::class);
        // like the real one: no manager for a class that is not an entity
        $registry->method('getManagerForClass')->willReturnCallback(fn (string $class): ?EntityManager => $this->em->getMetadataFactory()->isTransient($class) ? null : $this->em);
        $registry->method('getManagers')->willReturn(['default' => $this->em]);
        $this->taxonomies = new TaxonomyRegistry([
            'tags' => [],
            'sections' => ['max_depth' => 2],
            'categories' => ['max_depth' => null],
        ]);
        $this->terms = new TermRepository($this->em, $this->taxonomies);
        $this->assigner = new TermAssigner($registry);
        $this->fields = new TermFieldMetadataProvider($registry, $this->taxonomies, $this->externalFields());
        $this->slugger = new TermSlugger($this->em, $this->terms);
        $this->usage = new TermUsageCounter($this->fields, $this->registry);
        $this->merger = new TermMerger($this->fields, $this->terms, $this->registry);
        $this->requests = new RequestStack();
        $request = new Request();
        $request->setLocale('hu');
        $this->requests->push($request);
        $this->creator = new TermCreator($this->terms, $this->slugger, $this->em, new HgabkaUtils(new Container(new ParameterBag(['requiredlocales' => 'hu|en']))), $this->requests);
        // like in a project: the slugs are made when the terms are saved
        $events->addEventListener([Events::preFlush], new TermSlugListener($this->slugger));
        $events->addEventListener([Events::postLoad], new TermDefinitionListener($this->taxonomies));
        // the terms of the entities that have external fields: given after the flush, taken with a deleted entity
        $events->addEventListener([Events::onFlush, Events::postFlush], new TermAssignmentListener($this->assigner, $this->fields));
    }

    /**
     * The external fields of the test: the terms of a Document are not properties of it.
     *
     * @return list<array<string, mixed>>
     */
    protected function externalFields(): array
    {
        return [
            ['target' => Document::class, 'field' => 'tags', 'taxonomy' => 'tags', 'multiple' => true, 'max' => 3, 'allow_create' => true],
            ['target' => Document::class, 'field' => 'category', 'taxonomy' => 'categories', 'multiple' => false],
        ];
    }

    /**
     * The directories of the entities of the test: the bundle and the valid fixtures.
     *
     * @return list<string>
     */
    protected function entityPaths(): array
    {
        return [__DIR__ . '/../../src/Entity', __DIR__ . '/../Fixtures/Valid'];
    }

    /**
     * A term with titles (locale => title) under a parent (the root of the taxonomy if none): saved.
     *
     * @param array<string, string> $titles
     */
    protected function term(string $taxonomy, array $titles, ?Term $parent = null, bool $online = true): Term
    {
        $term = new Term($taxonomy);
        foreach ($titles as $locale => $title) {
            $term->setTitle($title, $locale);
        }
        $term->setOnline($online);
        $term->setParent($parent ?? $this->terms->getOrCreateRoot($taxonomy));
        $this->em->persist($term);
        $this->em->flush();

        return $term;
    }
}

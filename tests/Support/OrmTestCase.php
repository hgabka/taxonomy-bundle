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
use Hgabka\TaxonomyBundle\EventListener\TermSlugListener;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Slug\TermSlugger;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Metadata\MetadataFactory;
use PHPUnit\Framework\TestCase;

/**
 * A test on a real database: SQLite in memory, the schema made from the entities of the bundle, with the listeners of
 * the nested tree (Gedmo) and of the translations that a project has.
 */
abstract class OrmTestCase extends TestCase
{
    protected EntityManager $em;

    protected TermRepository $terms;

    protected TermSlugger $slugger;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('The pdo_sqlite extension is needed.');
        }

        $config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/../../src/Entity'], true);
        $config->enableNativeLazyObjects(true);

        $events = new EventManager();
        $events->addEventSubscriber(new TreeListener());
        $translatable = new TranslatableListener(new MetadataFactory(new AttributeDriver()));
        $events->addEventListener([Events::loadClassMetadata, Events::postLoad], $translatable);

        $this->em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config, $events);
        new SchemaTool($this->em)->createSchema($this->em->getMetadataFactory()->getAllMetadata());

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->em);
        $this->terms = new TermRepository($registry, new TaxonomyRegistry([
            'tags' => [],
            'sections' => ['max_depth' => 2],
            'categories' => ['max_depth' => null],
        ]));
        $this->slugger = new TermSlugger($this->em, $this->terms);
        // like in a project: the slugs are made when the terms are saved
        $events->addEventListener([Events::preFlush], new TermSlugListener($this->slugger));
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

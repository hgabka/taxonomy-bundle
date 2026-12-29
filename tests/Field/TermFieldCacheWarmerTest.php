<?php

namespace Hgabka\TaxonomyBundle\Tests\Field;

use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Field\TermFieldCacheWarmer;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * @coversNothing
 */
class TermFieldCacheWarmerTest extends OrmTestCase
{
    public function testAProjectWithGoodTermFieldsWarmsUpAndPreloadsNothing(): void
    {
        self::assertSame([], new TermFieldCacheWarmer($this->fields)->warmUp('/tmp'));
    }

    /**
     * The metadata warmer of Doctrine runs after this one and refuses a factory that has loaded something.
     */
    public function testTheSharedMetadataFactoryStaysAsItWas(): void
    {
        $em = new EntityManager($this->em->getConnection(), $this->em->getConfiguration(), $this->em->getEventManager());
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn(['default' => $em]);

        new TermFieldCacheWarmer(new TermFieldMetadataProvider($registry, $this->taxonomies))->warmUp('/tmp');

        self::assertSame([], $em->getMetadataFactory()->getLoadedMetadata());
    }
}

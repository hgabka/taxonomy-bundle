<?php

namespace Hgabka\TaxonomyBundle\Tests\DependencyInjection;

use Hgabka\TaxonomyBundle\HgabkaTaxonomyBundle;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The configuration as the extension of the bundle reads it.
 */
class ConfigurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.debug', true);
        $container->setParameter('kernel.project_dir', '/srv/app');

        new HgabkaTaxonomyBundle()->getContainerExtension()?->load([$config], $container);

        return $container;
    }

    public function testTheDefaultsAreNoTaxonomiesAndTheAdminRoles(): void
    {
        $container = $this->load([]);

        self::assertSame([], $container->getParameter('hgabka_taxonomy.taxonomies'));
        self::assertSame('ROLE_TAXONOMY_ADMIN', $container->getParameter('hgabka_taxonomy.editor_role'));
        self::assertSame('ROLE_TAXONOMY_ADMIN', $container->getParameter('hgabka_taxonomy.creator_role'));
    }

    public function testTheCodesKeepTheirUnderscores(): void
    {
        $container = $this->load(['taxonomies' => ['blog_topic' => [], 'blog_category' => ['max_depth' => 2]]]);

        /** @var array<string, array<string, mixed>> $taxonomies */
        $taxonomies = $container->getParameter('hgabka_taxonomy.taxonomies');
        self::assertSame(['blog_topic', 'blog_category'], array_keys($taxonomies));
    }

    public function testTheDepthIsOneUnlessGiven(): void
    {
        $container = $this->load(['taxonomies' => ['a' => [], 'b' => ['max_depth' => 3], 'c' => ['max_depth' => null]]]);

        /** @var array<string, array<string, mixed>> $taxonomies */
        $taxonomies = $container->getParameter('hgabka_taxonomy.taxonomies');
        self::assertSame(1, $taxonomies['a']['max_depth'], 'a flat list is the default');
        self::assertSame(3, $taxonomies['b']['max_depth']);
        self::assertNull($taxonomies['c']['max_depth'], 'an explicit null (~) is an unlimited depth');
    }

    public function testTheRegistryServiceGetsTheTaxonomies(): void
    {
        $container = $this->load(['taxonomies' => [
            'blog_topic' => ['name' => 'blog.topic', 'allow_create' => true, 'icon' => 'fa fa-tag'],
            'blog_category' => ['max_depth' => null],
        ]]);
        $container->getDefinition(TaxonomyRegistry::class)->setPublic(true);
        $container->compile();

        /** @var TaxonomyRegistry $registry */
        $registry = $container->get(TaxonomyRegistry::class);
        self::assertSame(['blog_topic', 'blog_category'], $registry->codes());
        self::assertSame('blog.topic', $registry->get('blog_topic')->getName());
        self::assertTrue($registry->get('blog_topic')->isAllowCreate());
        self::assertSame('fa fa-tag', $registry->get('blog_topic')->getIcon());
        self::assertTrue($registry->get('blog_category')->isUnlimited());
        self::assertSame('fa fa-sitemap', $registry->get('blog_category')->getIcon());
    }

    public function testACodeWithACapitalLetterIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['taxonomies' => ['BlogTopic' => []]]);
    }

    public function testADepthOfZeroIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['taxonomies' => ['blog_topic' => ['max_depth' => 0]]]);
    }

    public function testATextAsDepthIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['taxonomies' => ['blog_topic' => ['max_depth' => 'deep']]]);
    }
}

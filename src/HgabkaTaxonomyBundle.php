<?php

namespace Hgabka\TaxonomyBundle;

use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function is_int;
use function is_string;

class HgabkaTaxonomyBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_taxonomy';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('editor_role')
                    ->info('The role that may edit the terms in the admin')
                    ->defaultValue('ROLE_TAXONOMY_ADMIN')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('creator_role')
                    ->info('The role that may create terms (in the admin, and on the fly from the fields that allow it)')
                    ->defaultValue('ROLE_TAXONOMY_ADMIN')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('taxonomies')
                    ->info('The taxonomies: code => settings. The code is what the fields (#[TermField]) refer to.')
                    // the codes keep their underscores, nothing is normalized
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('code')
                    ->validate()
                        ->ifTrue(static fn (array $v): bool => [] !== array_filter(array_keys($v), static fn (int|string $code): bool => 1 !== preg_match(TaxonomyDefinition::CODE_PATTERN, (string) $code)))
                        ->thenInvalid('The code of a taxonomy is lower case letters, digits and underscores, starting with a letter (hgabka_taxonomy.taxonomies).')
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('name')
                                ->info('Translation key of the name; empty: "taxonomy.<code>"')
                                ->defaultNull()
                            ->end()
                            ->scalarNode('max_depth')
                                ->info('The number of the levels of the tree: 1 is a flat list (tags), 2 allows one level of children, null (~) is unlimited')
                                ->defaultValue(1)
                                ->validate()
                                    ->ifTrue(static fn (mixed $v): bool => null !== $v && (!is_int($v) || $v < 1))
                                    ->thenInvalid('The max_depth is a whole number of at least 1, or null for an unlimited depth, %s given.')
                                ->end()
                            ->end()
                            ->booleanNode('allow_create')
                                ->info('The default of the fields: may the editor create a new term on the fly (typically for flat tag lists)')
                                ->defaultFalse()
                            ->end()
                            ->scalarNode('icon')
                                ->info('CSS classes of the icon in the menu and the tree, e.g. "fa fa-tag"; empty: by the depth (a tag for a flat list, a sitemap for a tree)')
                                ->defaultNull()
                                ->validate()
                                    ->ifTrue(static fn (mixed $v): bool => null !== $v && !is_string($v))
                                    ->thenInvalid('The icon is a string of CSS classes.')
                                ->end()
                            ->end()
                            ->scalarNode('role')
                                ->info('The role that may edit the terms of this taxonomy; empty: the editor_role')
                                ->defaultNull()
                            ->end()
                        ->end()
                    ->end()
                    ->defaultValue([])
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('hgabka_taxonomy.editor_role', $config['editor_role'])
            ->set('hgabka_taxonomy.creator_role', $config['creator_role'])
            ->set('hgabka_taxonomy.taxonomies', $config['taxonomies'])
        ;

        $container->import('../config/services.php');
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->extension('doctrine', [
            'orm' => [
                'mappings' => [
                    'HgabkaTaxonomyBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'Hgabka\\TaxonomyBundle\\Entity',
                    ],
                ],
            ],
        ]);
    }
}

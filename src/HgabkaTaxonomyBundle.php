<?php

namespace Hgabka\TaxonomyBundle;

use Hgabka\TaxonomyBundle\Api\TaxonomyApiDescription;
use Hgabka\TaxonomyBundle\EventListener\PageTermsApiListener;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function is_int;
use function is_string;

class HgabkaTaxonomyBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_taxonomy';

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('external_fields')
                    ->info('Fields of entities that have no property for the terms (the entities of other bundles, as the media): name => settings. The terms are kept as TermAssignment rows.')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('target')->info('The entity (the class)')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('field')->info('The name of the field (it is not a property of the entity)')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('taxonomy')->info('The code of the taxonomy')->isRequired()->cannotBeEmpty()->end()
                            ->booleanNode('multiple')->info('The field holds many terms (false: one)')->defaultTrue()->end()
                            ->integerNode('max')->info('The most terms (only for a field of many terms); empty: no limit')->defaultNull()->min(1)->end()
                            ->booleanNode('allow_create')->info('May the editor type new terms into the field; empty: the setting of the taxonomy')->defaultNull()->end()
                            ->booleanNode('only_leaves')->info('Only terms without children may be chosen')->defaultFalse()->end()
                            ->scalarNode('form_data_method')->info('Where the data of the form is not the entity itself (a helper object): the method of the data that gives the entity, e.g. getMedia')->defaultNull()->end()
                            ->scalarNode('form_type')->info('The form type (the class) the field is added to: the form of the entity, e.g. the media file form; empty: the field is not added to any form')->defaultNull()->end()
                        ->end()
                    ->end()
                    ->defaultValue([])
                ->end()
                ->arrayNode('admin')
                    ->info('The admin of the terms')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('tree_usage_count')
                            ->info('Show the number of uses next to the terms in the tree (false: the number is only in the header and in the delete window of a term)')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('api')
                    ->info('The headless JSON API of the taxonomies and the terms (the routes are opt-in: config/routing_api.yaml)')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('cache_max_age')
                            ->info('The max-age (seconds) of the responses of the API')
                            ->defaultValue(300)
                            ->min(0)
                        ->end()
                        ->booleanNode('page_terms')
                            ->info('Put the terms of a page into the API form of the pages ("terms" key), when the node bundle is there')
                            ->defaultTrue()
                        ->end()
                    ->end()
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
                                ->info('A role the user needs besides the roles of the admin to work with the terms of this taxonomy; empty: the roles of the admin are enough')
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
            ->set('hgabka_taxonomy.taxonomies', $config['taxonomies'])
            ->set('hgabka_taxonomy.api.cache_max_age', $config['api']['cache_max_age'])
            ->set('hgabka_taxonomy.admin.tree_usage_count', $config['admin']['tree_usage_count'])
            ->set('hgabka_taxonomy.external_fields', array_values($config['external_fields']))
            ->set('hgabka_taxonomy.external_forms', self::externalForms($config['external_fields']))
        ;

        $container->import('../config/services.php');

        // the endpoints in the OpenAPI description of the node bundle (8.23)
        if (interface_exists('Hgabka\\NodeBundle\\Api\\OpenApi\\OpenApiProviderInterface')) {
            $container->services()
                ->set(TaxonomyApiDescription::class)
                ->tag('hgabka_node.openapi_provider')
            ;
        }

        // the terms of a page in its API form: only with the node bundle (it is not needed, the event is listened to by name)
        if ($config['api']['page_terms'] && class_exists('Hgabka\\NodeBundle\\Event\\PageNormalizeEvent')) {
            $container->services()
                ->set(PageTermsApiListener::class)
                ->autowire()
                ->tag('kernel.event_listener', ['event' => 'hgabka_node.api.normalize_page', 'method' => 'onNormalize'])
            ;
        }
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

    /**
     * The form types of the external fields: the form type => the fields it gets (the entity, the name of the field, the method of the form data that gives the entity).
     *
     * @param array<string, array<string, mixed>> $externalFields
     *
     * @return array<string, list<array{string, string, null|string}>>
     */
    private static function externalForms(array $externalFields): array
    {
        $forms = [];
        foreach ($externalFields as $item) {
            if (is_string($item['form_type'] ?? null) && '' !== $item['form_type']) {
                $forms[$item['form_type']][] = [(string) $item['target'], (string) $item['field'], is_string($item['form_data_method'] ?? null) ? $item['form_data_method'] : null];
            }
        }

        return $forms;
    }
}

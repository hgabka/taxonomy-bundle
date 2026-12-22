<?php

use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $services->load('Hgabka\\TaxonomyBundle\\', '../src/')
        ->exclude('../src/{Entity,Exception,Taxonomy,Field/TermFieldDescriptor.php,Validator/Constraint/TermField.php,HgabkaTaxonomyBundle.php}')
    ;

    $services->set(TaxonomyRegistry::class)
        ->args([param('hgabka_taxonomy.taxonomies')])
        ->public()
    ;
};

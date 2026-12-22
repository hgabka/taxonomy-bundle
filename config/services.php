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

    $services->set(TaxonomyRegistry::class)
        ->args([param('hgabka_taxonomy.taxonomies')])
        ->public()
    ;
};

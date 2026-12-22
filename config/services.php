<?php

use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $services->load('Hgabka\\TaxonomyBundle\\', '../src/')
        ->exclude('../src/{Admin,Entity,Exception,Taxonomy/TaxonomyDefinition.php,Taxonomy/TaxonomyRegistry.php,Field/TermFieldDescriptor.php,Usage/TermUsage.php,Taxonomy/ResolvedTerm.php,EventListener/PageTermsApiListener.php,Attribute,Validator/Constraint/TermField.php,Validator/Constraint/TermDepth.php,Validator/Constraint/TermTitled.php,Validator/Constraint/UniqueTermSlug.php,HgabkaTaxonomyBundle.php}')
    ;

    $services->set(TaxonomyAccess::class)
        ->args([service('security.authorization_checker'), service(TaxonomyRegistry::class)])
    ;

    $services->set('hg_taxonomy.admin.term', TermAdmin::class);

    $services->set(TaxonomyRegistry::class)
        ->args([param('hgabka_taxonomy.taxonomies')])
        ->public()
    ;
};

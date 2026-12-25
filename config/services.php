<?php

use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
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
        ->exclude('../src/{Admin,Api/TaxonomyApiDescription.php,Entity,Field/TermFieldMetadataProvider.php,Exception,Taxonomy/TaxonomyDefinition.php,Taxonomy/TaxonomyRegistry.php,Field/TermFieldDescriptor.php,Usage/TermUsage.php,Taxonomy/ResolvedTerm.php,EventListener/PageTermsApiListener.php,Attribute,Validator/Constraint/TermField.php,Validator/Constraint/TermDepth.php,Validator/Constraint/TermTitled.php,Validator/Constraint/UniqueTermSlug.php,HgabkaTaxonomyBundle.php}')
    ;

    $services->set(TaxonomyAccess::class)
        ->args([service('security.authorization_checker'), service(TaxonomyRegistry::class)])
    ;

    $services->set('hg_taxonomy.admin.term', TermAdmin::class);

    // the external fields (the entities of other bundles that have no term property) come from the configuration
    $services->set(TermFieldMetadataProvider::class)
        ->arg('$externalFields', param('hgabka_taxonomy.external_fields'))
    ;

    $services->set(TaxonomyRegistry::class)
        ->args([param('hgabka_taxonomy.taxonomies')])
        ->public()
    ;
};

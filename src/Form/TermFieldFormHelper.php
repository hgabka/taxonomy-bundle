<?php

namespace Hgabka\TaxonomyBundle\Form;

use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Form\Type\TermType;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use InvalidArgumentException;
use Sonata\AdminBundle\Form\FormMapper;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Adds the field of an entity that holds terms to the form of a Sonata admin: the taxonomy, whether it holds one term or
 * many, the limit and the leaves only come from the #[TermField] of the property, so they are said once, on the entity.
 *
 *     protected function configureFormFields(FormMapper $form): void
 *     {
 *         $this->termFieldFormHelper->add($form, 'topics');
 *     }
 */
final readonly class TermFieldFormHelper
{
    public function __construct(
        private TermFieldMetadataProvider $fields,
        private TaxonomyRegistry $taxonomies,
        private TaxonomyAccess $access,
        #[Autowire(service: 'hg_taxonomy.admin.term')]
        private TermAdmin $termAdmin,
    ) {
    }

    /**
     * The options of the TermType for the field of the entity; what is given overrides them.
     *
     * New terms may be typed into the field when the field (or else its taxonomy) allows it, and the user may create terms
     * (the create right of the admin of the terms) and work with the taxonomy (its role).
     *
     * @param class-string         $class     the entity
     * @param array<string, mixed> $overrides
     *
     * @throws InvalidTermFieldException
     * @throws UnknownTaxonomyException
     * @throws InvalidArgumentException
     *
     * @return array<string, mixed>
     */
    public function options(string $class, string $field, array $overrides = []): array
    {
        $descriptor = $this->fields->getField($class, $field);

        $taxonomy = $this->taxonomies->get($descriptor->taxonomy);

        return array_replace([
            'taxonomy' => $descriptor->taxonomy,
            'multiple' => $descriptor->multiple,
            'max' => $descriptor->max,
            'only_leaves' => $descriptor->onlyLeaves,
            'allow_create' => $descriptor->isAllowCreate($taxonomy) && $this->access->canAccess($descriptor->taxonomy) && $this->termAdmin->hasAccess('create'),
            // whether the field has to be filled is for the entity (its validation) to say
            'required' => false,
        ], $overrides);
    }

    /**
     * Adds the field to the form of the admin.
     *
     * @param FormMapper<object>   $form
     * @param array<string, mixed> $options options that are given besides the ones of the field, or instead of them
     *
     * @throws InvalidTermFieldException
     * @throws UnknownTaxonomyException
     * @throws InvalidArgumentException
     *
     * @return FormMapper<object>
     */
    public function add(FormMapper $form, string $field, array $options = []): FormMapper
    {
        return $form->add($field, TermType::class, $this->options($form->getAdmin()->getClass(), $field, $options));
    }
}

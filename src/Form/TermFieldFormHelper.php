<?php

namespace Hgabka\TaxonomyBundle\Form;

use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Form\Type\TermType;
use Sonata\AdminBundle\Form\FormMapper;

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
    public function __construct(private TermFieldMetadataProvider $fields)
    {
    }

    /**
     * The options of the TermType for the field of the entity; what is given overrides them.
     *
     * @param class-string         $class     the entity
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public function options(string $class, string $field, array $overrides = []): array
    {
        $descriptor = $this->fields->getField($class, $field);

        return array_replace([
            'taxonomy' => $descriptor->taxonomy,
            'multiple' => $descriptor->multiple,
            'max' => $descriptor->max,
            'only_leaves' => $descriptor->onlyLeaves,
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
     * @return FormMapper<object>
     */
    public function add(FormMapper $form, string $field, array $options = []): FormMapper
    {
        return $form->add($field, TermType::class, $this->options($form->getAdmin()->getClass(), $field, $options));
    }
}

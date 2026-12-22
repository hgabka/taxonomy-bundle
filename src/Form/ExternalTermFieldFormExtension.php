<?php

namespace Hgabka\TaxonomyBundle\Form;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\External\TermAssigner;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Form\Type\TermType;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

/**
 * Adds the external term fields (the fields of entities that have no term property, see the external_fields configuration)
 * to the form types they were given (form_type): a TermType field that is not mapped to the entity, filled from the terms
 * of the entity, and when the form is submitted well the terms are set on the entity (they are saved with it).
 */
final class ExternalTermFieldFormExtension extends AbstractTypeExtension
{
    /**
     * @param array<string, list<array{class-string, string, null|string}>> $forms the form type => the fields (the entity, the name, the method of the data of the form that gives the entity)
     */
    public function __construct(
        private readonly TermFieldMetadataProvider $fields,
        private readonly TermAssigner $assigner,
        private readonly TermFieldFormHelper $helper,
        #[Autowire(param: 'hgabka_taxonomy.external_forms')]
        private readonly array $forms = [],
    ) {
    }

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    /**
     * @throws InvalidTermFieldException
     * @throws UnknownTaxonomyException
     * @throws InvalidArgumentException
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $specs = $this->forms[$builder->getType()->getInnerType()::class] ?? [];
        if ([] === $specs) {
            return;
        }

        foreach ($specs as [$class, $field, $method]) {
            $descriptor = $this->fields->getField($class, $field);
            $builder->add($field, TermType::class, ['mapped' => false, 'constraints' => [$descriptor->toConstraint()]] + $this->helper->options($class, $field));
        }

        // POST_SET_DATA: the data mapper has set the fields that are not mapped to their own (empty) data by then
        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) use ($specs): void {
            foreach ($specs as [$class, $field, $method]) {
                $entity = $this->entityOf($event->getData(), $class, $method);
                if (null === $entity) {
                    continue;
                }

                $terms = $this->assigner->get($entity, $field);
                $event->getForm()->get($field)->setData($this->fields->getField($class, $field)->multiple ? new ArrayCollection($terms) : ($terms[0] ?? null));
            }
        });

        // the terms are set when the form went well; they are saved with the entity (a new entity: after its flush)
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($specs): void {
            $form = $event->getForm();
            if (!$form->isSynchronized()) {
                return;
            }

            foreach ($specs as [$class, $field, $method]) {
                $entity = $this->entityOf($form->getData(), $class, $method);
                if (null === $entity) {
                    continue;
                }

                $data = $form->get($field)->getData();
                $terms = $data instanceof Collection ? $data->toArray() : ($data instanceof Term ? [$data] : []);
                $this->assigner->assign($entity, $field, array_values(array_filter($terms, static fn (mixed $term): bool => $term instanceof Term)));
            }
        });
    }

    /**
     * The entity the data of the form stands for: the data itself, or what the method of the data gives (the form of the
     * media is made on a helper object that holds the media).
     *
     * @param class-string $class
     */
    private function entityOf(mixed $data, string $class, ?string $method): ?object
    {
        if (null !== $method && is_object($data) && !$data instanceof $class && method_exists($data, $method)) {
            $data = $data->{$method}();
        }

        return $data instanceof $class ? $data : null;
    }
}

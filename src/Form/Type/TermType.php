<?php

namespace Hgabka\TaxonomyBundle\Form\Type;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityRepository;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Form\TypedTitles;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TermCreator;
use InvalidArgumentException;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Exception\InvalidConfigurationException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Chooses the terms of a taxonomy: one term or many (the multiple option, as the field of the entity is). It is a
 * select of the terms in the order of the tree, the levels indented. The Sonata admin makes it a Select2 by itself,
 * the attributes below are the ones it reads (the limit of the terms, the clear button).
 *
 * All the terms are there for the editor, the offline ones marked: the field of an entity does not depend on the
 * language, what is shown in a language is decided where it is shown.
 */
class TermType extends AbstractType
{
    /** the start of the value of a term in a field that allows new terms: "t:12" */
    public const string VALUE_PREFIX = 't:';

    public function __construct(
        private readonly TaxonomyRegistry $taxonomies,
        private readonly TranslatorInterface $translator,
        private readonly TermCreator $creator,
    ) {
    }

    /**
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Term::class,
            'max' => null,
            'only_leaves' => false,
            'allow_create' => false,
            'query_builder' => static fn (Options $options): callable => static fn (EntityRepository $repository) => $repository->createQueryBuilder('t')
                ->where('t.taxonomy = :taxonomy')
                ->andWhere('t.parent IS NOT NULL')
                ->setParameter('taxonomy', $options['taxonomy'])
                ->orderBy('t.lft', 'ASC'),
            'choice_label' => fn (Term $term): string => $this->label($term),
            'choice_attr' => fn (Options $options): callable => fn (Term $term): array => $this->attributes($term, $options['only_leaves']),
            'choice_translation_domain' => false,
        ]);

        // with new terms allowed the value of a term is "t:<id>", so that a title that is typed in (any text, a number too)
        // can never be taken for a term. The values are not the plain ids then, so the loader of the ids is not used.
        $resolver->addNormalizer('choice_value', static fn (Options $options, mixed $value): mixed => $options['allow_create'] ? static fn (?Term $term): string => null === $term ? '' : self::VALUE_PREFIX . $term->getId() : $value);
        $resolver->addNormalizer('id_reader', static fn (Options $options, mixed $reader): mixed => $options['allow_create'] ? null : $reader);

        $resolver->setRequired('taxonomy');
        $resolver->setAllowedTypes('taxonomy', 'string');
        $resolver->setAllowedTypes('max', ['null', 'int']);
        $resolver->setAllowedTypes('only_leaves', 'bool');
        $resolver->setAllowedTypes('allow_create', 'bool');
        $resolver->setAllowedValues('max', static fn (?int $max): bool => null === $max || $max >= 1);

        // an unknown taxonomy stops here, with the known ones
        $resolver->setNormalizer('taxonomy', fn (Options $options, string $code): string => $this->taxonomies->get($code)->getCode());
        $resolver->setNormalizer('max', static function (Options $options, ?int $max): ?int {
            if (null !== $max && !$options['multiple']) {
                throw new InvalidConfigurationException('The max option of TermType is for a field of many terms (multiple), this one holds one.');
            }

            return $max;
        });
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['allow_create']) {
            return;
        }

        // what the editor typed in as new, from the submitted values to the end of the submit
        $typed = new TypedTitles();
        $multiple = (bool) $options['multiple'];
        $taxonomy = (string) $options['taxonomy'];

        // the values of the terms stay, the rest is a title: the choice list would refuse it
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use ($typed, $multiple): void {
            $data = $event->getData();
            $values = is_array($data) ? $data : (null === $data ? [] : [$data]);

            $kept = [];
            $titles = [];
            foreach ($values as $value) {
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ('' === $value) {
                    continue;
                }

                if (1 === preg_match('/^' . preg_quote(self::VALUE_PREFIX, '/') . '\d+$/', $value)) {
                    $kept[] = $value;
                } else {
                    $titles[] = $value;
                }
            }

            $typed->put($titles);
            $event->setData($multiple ? $kept : ($kept[0] ?? null));
        }, 100);

        // the new terms join the chosen ones (before the collection is merged into the one of the entity)
        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event) use ($typed, $multiple, $taxonomy): void {
            $titles = $typed->take();
            if ([] === $titles) {
                return;
            }

            $valid = array_values(array_filter($titles, fn (string $title): bool => $this->creator->isTitle($title)));
            if (count($valid) < count($titles)) {
                $event->getForm()->addError(new FormError($this->translator->trans('hg_taxonomy.validation.title_invalid', ['{{ length }}' => (string) TermCreator::TITLE_LENGTH], 'validators')));
            }

            $terms = $this->creator->resolve($taxonomy, $valid);
            if ([] === $terms) {
                return;
            }

            if ($multiple) {
                $data = $event->getData();
                $chosen = $data instanceof Collection ? $data : new ArrayCollection(is_array($data) ? $data : []);
                foreach ($terms as $term) {
                    if (!$chosen->contains($term)) {
                        $chosen->add($term);
                    }
                }
                $event->setData($chosen);
            } else {
                $event->setData($terms[0]);
            }
        }, 100);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $attributes = ['data-sonata-select2-allow-clear' => $options['required'] ? 'false' : 'true'];
        if ($options['allow_create']) {
            // the Select2 of the Sonata admin lets a new title be typed in
            $attributes['data-sonata-select2-allow-tags'] = 'true';
        }
        if (null !== $options['max']) {
            $attributes['data-sonata-select2-maximumSelectionLength'] = (string) $options['max'];
        }
        if ($options['multiple'] && !isset($view->vars['attr']['data-placeholder']) && !isset($view->vars['attr']['placeholder'])) {
            // the empty select of many terms says what it is for
            $attributes['data-placeholder'] = $this->translator->trans($options['allow_create'] ? 'hg_taxonomy.form.placeholder_create' : 'hg_taxonomy.form.placeholder', [], 'messages');
        }
        $view->vars['attr'] = array_replace($view->vars['attr'], $attributes);

        if (!isset($options['help']) && [] === $view->vars['choices']) {
            $view->vars['help'] = $this->translator->trans($options['allow_create'] ? 'hg_taxonomy.form.empty_create' : 'hg_taxonomy.form.empty', [], 'messages');
            $view->vars['help_translation_domain'] = false;
        }
    }

    public function getParent(): string
    {
        return EntityType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'hg_term';
    }

    /**
     * The title of the term, indented by its level, an offline one marked.
     *
     * @throws InvalidArgumentException
     */
    private function label(Term $term): string
    {
        $label = $term->getOptionLabel();

        return $term->isEffectivelyOnline() ? $label : $label . ' (' . $this->translator->trans('hg_taxonomy.term.offline', [], 'messages') . ')';
    }

    /**
     * The attributes of an option: "disabled" for a term that has children when only the leaves may be chosen.
     *
     * @return array<string, string>
     */
    private function attributes(Term $term, bool $onlyLeaves): array
    {
        if ($onlyLeaves && null !== $term->getLeft() && null !== $term->getRight() && $term->getRight() - $term->getLeft() > 1) {
            return ['disabled' => 'disabled'];
        }

        return [];
    }
}

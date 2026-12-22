<?php

namespace Hgabka\TaxonomyBundle\Form\Type;

use Doctrine\ORM\EntityRepository;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Exception\InvalidConfigurationException;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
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
    public function __construct(
        private readonly TaxonomyRegistry $taxonomies,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Term::class,
            'max' => null,
            'only_leaves' => false,
            'query_builder' => static fn (Options $options): callable => static fn (EntityRepository $repository) => $repository->createQueryBuilder('t')
                ->where('t.taxonomy = :taxonomy')
                ->andWhere('t.parent IS NOT NULL')
                ->setParameter('taxonomy', $options['taxonomy'])
                ->orderBy('t.lft', 'ASC'),
            'choice_label' => fn (Term $term): string => $this->label($term),
            'choice_attr' => fn (Options $options): callable => fn (Term $term): array => $this->attributes($term, $options['only_leaves']),
            'choice_translation_domain' => false,
        ]);

        $resolver->setRequired('taxonomy');
        $resolver->setAllowedTypes('taxonomy', 'string');
        $resolver->setAllowedTypes('max', ['null', 'int']);
        $resolver->setAllowedTypes('only_leaves', 'bool');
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

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $attributes = ['data-sonata-select2-allow-clear' => $options['required'] ? 'false' : 'true'];
        if (null !== $options['max']) {
            $attributes['data-sonata-select2-maximumSelectionLength'] = (string) $options['max'];
        }
        $view->vars['attr'] = array_replace($view->vars['attr'], $attributes);

        if (!isset($options['help']) && [] === $view->vars['choices']) {
            $view->vars['help'] = $this->translator->trans('hg_taxonomy.form.empty', [], 'messages');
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

<?php

namespace Hgabka\TaxonomyBundle\Form;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * The options of the form of a term: the title and the slug of every language of the project, on tabs (when there is
 * more than one language; the widget of the utils bundle leaves the tabs out for one).
 */
final readonly class TermFormOptions
{
    public function __construct(private HgabkaUtils $utils)
    {
    }

    /**
     * The options of the "translations" field: a tab for every language of the project, none of the fields is required
     * by itself (a term needs a title in at least one language, TermTitled keeps that).
     *
     * @throws ParameterNotFoundException
     *
     * @return array<string, mixed>
     */
    public function translations(): array
    {
        return [
            'label' => false,
            'translatable_class' => Term::class,
            'enabled_locales' => $this->utils->getAvailableLocales(),
            'required' => false,
            'children_excluded' => '*',
            'children' => [
                'title' => [
                    'label' => 'hg_taxonomy.label.title',
                    'required' => false,
                    'child_type' => TextType::class,
                ],
                'slug' => [
                    'label' => 'hg_taxonomy.label.slug',
                    'required' => false,
                    'child_type' => TextType::class,
                    'help' => 'hg_taxonomy.help.slug',
                ],
            ],
        ];
    }
}

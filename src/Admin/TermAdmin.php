<?php

namespace Hgabka\TaxonomyBundle\Admin;

use Hgabka\TaxonomyBundle\Controller\TermController;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\UtilsBundle\Admin\NestedTreeAdmin;
use LogicException;
use Override;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The tree editor of the terms of a taxonomy: the taxonomies are in the menu of the admin, the page of one opens on the
 * root of its tree (see TermController), the tree on the left, the form of the selected term on the right.
 *
 * @extends NestedTreeAdmin<Term>
 */
#[AutoconfigureTag('sonata.admin', [
    'model_class' => Term::class,
    'controller' => TermController::class,
    'manager_type' => 'orm',
    'group' => 'hg_taxonomy.group',
    'label' => 'hg_taxonomy.admin.term',
    'icon' => '<i class="fa fa-sitemap"></i>',
    'label_translator_strategy' => 'sonata.admin.label.strategy.underscore',
    'translation_domain' => 'messages',
])]
class TermAdmin extends NestedTreeAdmin
{
    private ?TaxonomyAccess $taxonomyAccess = null;

    #[Required]
    public function setTaxonomyAccess(TaxonomyAccess $taxonomyAccess): void
    {
        $this->taxonomyAccess = $taxonomyAccess;
    }

    #[Override]
    public function toString(object $object): string
    {
        return (string) $object;
    }

    #[Override]
    public function getEntityName(string $locale): string
    {
        return $this->getTranslator()->trans('hg_taxonomy.term.entity', [], 'messages', $locale);
    }

    #[Override]
    public function getSubEntityName(string $locale): string
    {
        return $this->getTranslator()->trans('hg_taxonomy.term.sub_entity', [], 'messages', $locale);
    }

    /**
     * A term needs its taxonomy when it is made: it is the one of the term the page is on (the selected one, or the
     * parent of the new one), or the one the page was asked for.
     */
    #[Override]
    protected function createNewInstance(): object
    {
        return new Term($this->currentTaxonomy());
    }

    #[Override]
    protected function alterNewInstance(object $object): void
    {
        // the "new subterm" form posts to the subcreate action with the id of the parent in the query
        $parent = $this->termOfRequest('parent');
        if ($parent instanceof Term) {
            $object->setParent($parent);
        }
    }

    /**
     * The dashboard card leads to the taxonomies the user may work with, one button for each (the usual "new" and "list"
     * buttons would lead to no taxonomy).
     *
     * @param array<string, array<string, mixed>> $actions
     *
     * @return array<string, array<string, mixed>>
     */
    #[Override]
    protected function configureDashboardActions(array $actions): array
    {
        $actions = [];
        if (null === $this->taxonomyAccess || !$this->hasAccess('list')) {
            return $actions;
        }

        foreach ($this->taxonomyAccess->accessible() as $code => $taxonomy) {
            $actions[$code] = [
                'label' => $taxonomy->getName(),
                'translation_domain' => 'messages',
                'url' => $this->generateUrl('list', ['taxonomy' => $code]),
                'icon' => $taxonomy->getIcon(),
            ];
        }

        return $actions;
    }

    #[Override]
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        parent::configureRoutes($collection);

        $collection->remove('show');
        $collection->remove('export');
        $collection->remove('batch');
    }

    #[Override]
    protected function configureFormFields(FormMapper $form): void
    {
        $form->add('online', CheckboxType::class, [
            'label' => 'hg_taxonomy.label.online',
            'required' => false,
        ]);
    }

    private function currentTaxonomy(): string
    {
        $term = $this->termOfRequest('parent') ?? $this->termOfRequest($this->getIdParameter());
        if ($term instanceof Term) {
            return $term->getTaxonomy();
        }

        $taxonomy = $this->hasRequest() ? $this->getRequest()->query->get('taxonomy') : null;
        if (is_string($taxonomy) && '' !== $taxonomy) {
            return $taxonomy;
        }

        throw new LogicException('A new term needs its taxonomy: the page has to know the selected term, the parent or the taxonomy.');
    }

    private function termOfRequest(string $parameter): ?Term
    {
        if (!$this->hasRequest()) {
            return null;
        }

        $request = $this->getRequest();
        $id = $request->query->getInt($parameter) ?: $request->attributes->getInt($parameter);
        if ($id <= 0) {
            return null;
        }

        $term = $this->getModelManager()->find(Term::class, $id);

        return $term instanceof Term ? $term : null;
    }
}

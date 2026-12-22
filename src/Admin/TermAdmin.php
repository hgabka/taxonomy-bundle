<?php

namespace Hgabka\TaxonomyBundle\Admin;

use A2lix\TranslationFormBundle\Form\Type\TranslationsType;
use Hgabka\TaxonomyBundle\Controller\TermController;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Form\TermFormOptions;
use Hgabka\TaxonomyBundle\Form\Type\TermParentType;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\UtilsBundle\Admin\NestedTreeAdmin;
use Hgabka\UtilsBundle\Form\Type\StaticControlType;
use InvalidArgumentException;
use LogicException;
use Override;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\UnexpectedValueException;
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

    private ?TaxonomyRegistry $taxonomies = null;

    private ?TermRepository $termRepository = null;

    private ?TermFormOptions $formOptions = null;

    /** @var null|list<int> the ids of the hidden roots of the trees */
    private ?array $rootIds = null;

    /** @var array<int, int> term id => in how many places it is used (for the labels of the tree) */
    private array $usageCounts = [];

    /** the form that is being built is the one of the "new subterm" modal */
    private bool $subForm = false;

    #[Required]
    public function setTaxonomyAccess(TaxonomyAccess $taxonomyAccess): void
    {
        $this->taxonomyAccess = $taxonomyAccess;
    }

    #[Required]
    public function setTaxonomies(TaxonomyRegistry $taxonomies): void
    {
        $this->taxonomies = $taxonomies;
    }

    #[Required]
    public function setFormOptions(TermFormOptions $formOptions): void
    {
        $this->formOptions = $formOptions;
    }

    #[Required]
    public function setTermRepository(TermRepository $termRepository): void
    {
        $this->termRepository = $termRepository;
    }

    /**
     * How many places the terms are used in (term id => count): the tree shows it next to the title.
     *
     * @param array<int, int> $usageCounts
     */
    public function setUsageCounts(array $usageCounts): void
    {
        $this->usageCounts = $usageCounts;
    }

    /**
     * The root of a tree stands for its taxonomy: it shows the name of the taxonomy.
     *
     * @param Term $object
     *
     * @throws InvalidArgumentException
     */
    #[Override]
    public function toString(object $object): string
    {
        if ($object->isRoot()) {
            return $this->taxonomyName($object->getTaxonomy());
        }

        return (string) $object;
    }

    /**
     * The title of a node of the tree (an array of the hierarchy of TermRepository): the root is the taxonomy, a term is
     * the title in the language of the editor, or the first one it has.
     *
     * @param array<string, mixed> $node
     *
     * @throws InvalidArgumentException
     */
    #[Override]
    public function toStringInTree($node): string
    {
        if ($this->isRootNode($node)) {
            return $this->taxonomyName((string) ($node['taxonomy'] ?? ''));
        }

        $titles = is_array($node['titles'] ?? null) ? $node['titles'] : [];
        $locale = $this->hasRequest() ? $this->getRequest()->getLocale() : null;
        $title = (string) (null !== $locale && isset($titles[$locale]) ? $titles[$locale] : (reset($titles) ?: '#' . ($node['id'] ?? '?')));
        $uses = $this->usageCounts[(int) ($node['id'] ?? 0)] ?? 0;

        return $uses > 0 ? sprintf('%s (%d)', $title, $uses) : $title;
    }

    /**
     * The icon of a node of the tree (used by the tree template of utils-bundle): the root has the icon of its taxonomy,
     * an offline term the broken chain, the others a tag, or a folder when they have subterms.
     *
     * @param array<string, mixed> $node
     *
     * @throws UnknownTaxonomyException
     */
    public function getTreeIcon(array $node): ?string
    {
        if ($this->isRootNode($node)) {
            $code = (string) ($node['taxonomy'] ?? '');

            return null !== $this->taxonomies && $this->taxonomies->has($code) ? $this->taxonomies->get($code)->getIcon() : null;
        }

        if (true === ($node['hidden'] ?? false)) {
            return 'fa fa-chain-broken';
        }

        return ((int) ($node['rgt'] ?? 0)) - ((int) ($node['lft'] ?? 0)) > 1 ? 'fa fa-folder-o' : 'fa fa-tag';
    }

    /**
     * The hidden root cannot be moved: it is the taxonomy.
     */
    public function canBeMoved(int $id): bool
    {
        return !in_array($id, $this->rootIds(), true);
    }

    /**
     * @throws InvalidArgumentException
     */
    #[Override]
    public function getEntityName(string $locale): string
    {
        return $this->getTranslator()->trans('hg_taxonomy.term.entity', [], 'messages', $locale);
    }

    /**
     * @throws InvalidArgumentException
     */
    #[Override]
    public function getSubEntityName(string $locale): string
    {
        return $this->getTranslator()->trans('hg_taxonomy.term.sub_entity', [], 'messages', $locale);
    }

    /**
     * The form of the "new subterm" modal has no parent field: the parent is the term the modal was opened on.
     */
    #[Override]
    public function getSubFormBuilder(): FormBuilderInterface
    {
        $this->subForm = true;

        try {
            return parent::getSubFormBuilder();
        } finally {
            $this->subForm = false;
        }
    }

    /**
     * A term needs its taxonomy when it is made: it is the one of the term the page is on (the selected one, or the
     * parent of the new one), or the one the page was asked for.
     *
     * @throws UnknownTaxonomyException
     * @throws BadRequestException
     * @throws LogicException
     * @throws UnexpectedValueException
     */
    #[Override]
    protected function createNewInstance(): object
    {
        $taxonomy = $this->currentTaxonomy();

        return new Term($taxonomy)->setDefinition($this->taxonomies?->has($taxonomy) ? $this->taxonomies->get($taxonomy) : null);
    }

    /**
     * @throws UnexpectedValueException
     */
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
     * @throws UnknownTaxonomyException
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

        // delete a term and move where it is used to another one
        $collection->add('merge', '{id}/merge');
    }

    /**
     * @return array<mixed>
     */
    #[Override]
    protected function getAccessMapping(): array
    {
        return [...parent::getAccessMapping(), 'merge' => 'DELETE'];
    }

    /**
     * @throws LogicException
     */
    #[Override]
    protected function configureFormFields(FormMapper $form): void
    {
        $term = $this->getSubject();

        // the root stands for the taxonomy, there is nothing to edit in it
        if ($term->isRoot() && null !== $term->getId()) {
            $form->add('taxonomy_name', StaticControlType::class, [
                'label' => 'hg_taxonomy.label.taxonomy',
                'mapped' => false,
                'html' => htmlspecialchars($this->taxonomyName($term->getTaxonomy())),
            ]);

            return;
        }

        $form->add('translations', TranslationsType::class, $this->formOptions?->translations() ?? throw new LogicException('The form options of the terms are not injected.'));

        // the parent comes before the online flag
        if (!$this->subForm && $this->hasLevels($term)) {
            $form->add('parent', TermParentType::class, [
                'label' => 'hg_taxonomy.label.parent',
                'term' => $term,
            ]);
        }

        $form->add('online', CheckboxType::class, [
            'label' => 'hg_taxonomy.label.online',
            'required' => false,
        ]);
    }

    /**
     * Does the taxonomy of the term have levels (a flat list has none: its terms are all under the root)?
     *
     * @throws UnknownTaxonomyException
     */
    private function hasLevels(Term $term): bool
    {
        return null !== $this->taxonomies && $this->taxonomies->has($term->getTaxonomy()) && $this->taxonomies->get($term->getTaxonomy())->isHierarchical();
    }

    /**
     * @param array<string, mixed> $node
     */
    private function isRootNode(array $node): bool
    {
        return 0 === (int) ($node['lvl'] ?? -1);
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownTaxonomyException
     */
    private function taxonomyName(string $code): string
    {
        $name = null !== $this->taxonomies && $this->taxonomies->has($code) ? $this->taxonomies->get($code)->getName() : $code;

        return $this->getTranslator()->trans($name, [], 'messages');
    }

    /**
     * @return list<int>
     */
    private function rootIds(): array
    {
        if (null === $this->rootIds) {
            $this->rootIds = [];
            foreach ($this->termRepository?->findBy(['parent' => null]) ?? [] as $root) {
                $this->rootIds[] = (int) $root->getId();
            }
        }

        return $this->rootIds;
    }

    /**
     * @throws BadRequestException
     * @throws LogicException
     * @throws UnexpectedValueException
     */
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

    /**
     * @throws BadRequestException
     * @throws UnexpectedValueException
     */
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

<?php

namespace Hgabka\TaxonomyBundle\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Doctrine\Persistence\ManagerRegistry;
use Exception;
use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRoots;
use Hgabka\TaxonomyBundle\Taxonomy\TermDepthRule;
use Hgabka\TaxonomyBundle\Usage\TermMerger;
use Hgabka\TaxonomyBundle\Usage\TermUsage;
use Hgabka\TaxonomyBundle\Usage\TermUsageCounter;
use Hgabka\UtilsBundle\Controller\NestedTreeCRUDController;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Sonata\AdminBundle\Exception\ModelManagerThrowable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page of a taxonomy opens on the root of its tree: the menu leads to it with the code of the taxonomy, this finds
 * (or makes, for the one who may create terms) the root and goes on to the tree editor of the utils bundle.
 */
class TermController extends NestedTreeCRUDController
{
    public function __construct(
        ManagerRegistry $doctrine,
        private readonly TaxonomyRoots $roots,
        private readonly TaxonomyRegistry $taxonomies,
        private readonly TermRepository $terms,
        private readonly TermDepthRule $depthRule,
        private readonly TranslatorInterface $translator,
        private readonly TermUsageCounter $usage,
        private readonly TermMerger $merger,
        #[Autowire(param: 'hgabka_taxonomy.admin.tree_usage_count')]
        private readonly bool $treeUsageCount = true,
    ) {
        parent::__construct($doctrine);
    }

    /**
     * @throws NotFoundHttpException
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws Exception
     * @throws ModelManagerThrowable
     */
    public function listAction(Request $request): Response
    {
        $id = RequestHelper::get($request, $this->admin->getIdParameter());

        if (empty($id)) {
            return $this->openTaxonomy($request);
        }

        $term = $this->admin->getModelManager()->find(Term::class, $id);
        if (!$term instanceof Term) {
            throw $this->createNotFoundException('There is no such term.');
        }

        // the role of the taxonomy of the term is kept by the TermAccessListener
        return parent::listAction($request);
    }

    /**
     * A move in the tree is looked at before it is made: the new parent has to be of the same taxonomy, not in the
     * subtree of the term, and the term with its descendants must not get deeper than the taxonomy allows.
     *
     * @throws InvalidArgumentException
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws BadRequestException
     * @throws LogicException
     * @throws RuntimeException
     */
    public function reorderAction(Request $request): Response
    {
        $parents = RequestHelper::get($request, 'parent');
        if (is_array($parents)) {
            foreach ($parents as $id => $parentId) {
                $term = $this->terms->find((int) $id);
                $parent = $this->terms->find((int) $parentId);
                if (!$term instanceof Term || !$parent instanceof Term) {
                    continue;
                }

                $violation = $this->depthRule->violation($term, $parent);
                if (null !== $violation) {
                    return new JsonResponse(['Error' => $this->translator->trans($violation['message'], $violation['parameters'], 'validators')], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            }
        }

        return parent::reorderAction($request);
    }

    /**
     * Deletes a term and moves where it is used to another term of the taxonomy (the target, posted from the delete
     * modal): the fields that held the term hold the target, the children of the term go up, the term is deleted.
     *
     * @throws HttpException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    public function mergeAction(Request $request): Response
    {
        $id = RequestHelper::get($request, $this->admin->getIdParameter());
        $from = $this->terms->find((int) $id);
        if (!$from instanceof Term || $from->isRoot()) {
            throw $this->createNotFoundException('There is no such term.');
        }

        $this->admin->checkAccess('merge', $from);
        $back = new RedirectResponse($this->admin->generateUrl('list', [$this->admin->getIdParameter() => $from->getId()]));

        if (!$request->isMethod('POST')) {
            return $back;
        }

        $this->validateCsrfToken($request, 'sonata.merge');

        $to = $this->terms->find((int) RequestHelper::get($request, 'target'));
        if (!$to instanceof Term) {
            $this->addFlash('sonata_flash_error', $this->translator->trans('hg_taxonomy.merge.error.target', [], 'messages'));

            return $back;
        }

        $violation = $this->merger->violation($from, $to);
        if (null !== $violation) {
            $this->addFlash('sonata_flash_error', $this->translator->trans($violation, [], 'messages'));

            return $back;
        }

        $fromTitle = (string) $from;
        $moved = $this->merger->merge($from, $to);
        $this->addFlash('sonata_flash_success', $this->translator->trans('hg_taxonomy.merge.success', ['%count%' => $moved, '%from%' => $fromTitle, '%target%' => (string) $to], 'messages'));

        return new RedirectResponse($this->admin->generateUrl('list', [$this->admin->getIdParameter() => $to->getId()]));
    }

    /**
     * The tree editor of the utils bundle is shown with the template of the taxonomy bundle: the tree has the number of
     * uses next to the terms, the term says where it is used, and its delete modal can merge.
     *
     * @param array<string, mixed> $parameters
     *
     * @throws InvalidArgumentException
     */
    protected function render(string $view, array $parameters = [], ?Response $response = null): Response
    {
        $object = $parameters['object'] ?? null;
        if ('@HgabkaUtils/Admin/NestedTree/list.html.twig' === $view && $object instanceof Term) {
            if ($this->treeUsageCount && $this->admin instanceof TermAdmin) {
                $this->admin->setUsageCounts($this->usage->countAll($object->getTaxonomy()));
            }

            $usages = $this->usage->usages($object);
            $view = '@HgabkaTaxonomy/Admin/list.html.twig';
            $parameters += [
                'usages' => $usages,
                'usage_total' => array_sum(array_map(static fn (TermUsage $usage): int => $usage->count, $usages)),
                'merge_targets' => $object->isRoot() ? [] : array_values(array_filter(
                    $this->terms->findByTaxonomy($object->getTaxonomy(), null, false),
                    static fn (Term $term): bool => $term->getId() !== $object->getId(),
                )),
                'merge_token' => $this->getCsrfToken('sonata.merge'),
            ];
        }

        return parent::render($view, $parameters, $response);
    }

    /**
     * The admin deletes a term with its entity manager, and the key of the parent column would take the whole subtree
     * with it: the children go up to the place of the term first.
     *
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     */
    protected function preDelete(Request $request, object $object): ?Response
    {
        if ($object instanceof Term && !$object->isRoot()) {
            $this->terms->liftChildren($object);
        }

        return parent::preDelete($request, $object);
    }

    /**
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    private function openTaxonomy(Request $request): Response
    {
        $this->admin->checkAccess('list');

        $code = (string) $request->query->get('taxonomy', '');

        try {
            $definition = $this->taxonomies->get($code);
            $root = $this->roots->forTaxonomy($code, $this->admin->hasAccess('create'));
        } catch (UnknownTaxonomyException $exception) {
            throw $this->createNotFoundException($exception->getMessage(), $exception);
        }

        if (null === $root) {
            // the taxonomy has no terms and the user may not make the first one
            return $this->render('@HgabkaTaxonomy/Admin/empty.html.twig', [
                'taxonomy' => $definition,
                'admin' => $this->admin,
                'base_template' => $this->getBaseTemplate(),
            ]);
        }

        return new RedirectResponse($this->admin->generateUrl('list', [$this->admin->getIdParameter() => $root->getId()]));
    }
}

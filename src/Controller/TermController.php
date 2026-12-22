<?php

namespace Hgabka\TaxonomyBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRoots;
use Hgabka\TaxonomyBundle\Taxonomy\TermDepthRule;
use Hgabka\UtilsBundle\Controller\NestedTreeCRUDController;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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
    ) {
        parent::__construct($doctrine);
    }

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
     * The admin deletes a term with its entity manager, and the key of the parent column would take the whole subtree
     * with it: the children go up to the place of the term first.
     */
    protected function preDelete(Request $request, object $object): ?Response
    {
        if ($object instanceof Term && !$object->isRoot()) {
            $this->terms->liftChildren($object);
        }

        return parent::preDelete($request, $object);
    }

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

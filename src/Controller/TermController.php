<?php

namespace Hgabka\TaxonomyBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRoots;
use Hgabka\UtilsBundle\Controller\NestedTreeCRUDController;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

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

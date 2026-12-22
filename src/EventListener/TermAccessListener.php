<?php

namespace Hgabka\TaxonomyBundle\EventListener;

use Hgabka\TaxonomyBundle\Controller\TermController;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Keeps the role of a taxonomy (a further condition on top of the roles of the admin) in every action of the admin of
 * the terms: the terms the request is about (the one the page is on, the parent of a new one, the ones that are moved)
 * and the taxonomy it asks for are looked at, and if the user may not work with one of their taxonomies, it is a 403.
 */
#[AsEventListener]
final readonly class TermAccessListener
{
    public function __construct(
        private TermRepository $terms,
        private TaxonomyAccess $access,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws UnknownTaxonomyException
     * @throws BadRequestException
     */
    public function __invoke(ControllerEvent $event): void
    {
        $controller = $event->getController();
        $object = is_array($controller) ? $controller[0] : $controller;
        if (!$object instanceof TermController) {
            return;
        }

        foreach ($this->taxonomiesOf($event->getRequest()) as $taxonomy) {
            if (!$this->access->canAccess($taxonomy)) {
                throw new AccessDeniedException(sprintf('You may not work with the terms of the taxonomy "%s".', $taxonomy));
            }
        }
    }

    /**
     * The codes of the taxonomies the request is about.
     *
     * @throws BadRequestException
     *
     * @return list<string>
     */
    private function taxonomiesOf(Request $request): array
    {
        $codes = [];
        $code = $this->value($request, 'taxonomy');
        if (is_string($code) && '' !== $code) {
            $codes[$code] = true;
        }

        $ids = [];
        // the page ("id"), the parent of a new term ("parent"), the terms that are moved ("nodes" and their new parents), the term
        // a term is merged into ("target")
        foreach (['id', 'parent', 'nodes', 'target'] as $name) {
            $value = $this->value($request, $name);
            foreach (is_array($value) ? [...array_keys($value), ...array_values($value)] : [$value] as $item) {
                if (is_scalar($item) && ctype_digit((string) $item) && (int) $item > 0) {
                    $ids[(int) $item] = true;
                }
            }
        }

        if ([] !== $ids) {
            foreach ($this->terms->findBy(['id' => array_keys($ids)]) as $term) {
                $codes[$term->getTaxonomy()] = true;
            }
        }

        return array_map(strval(...), array_keys($codes));
    }

    /**
     * @throws BadRequestException
     */
    private function value(Request $request, string $name): mixed
    {
        return $request->attributes->get($name) ?? $request->query->all()[$name] ?? $request->request->all()[$name] ?? null;
    }
}

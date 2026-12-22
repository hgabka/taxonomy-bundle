<?php

namespace Hgabka\TaxonomyBundle\Controller\ArgumentResolver;

use Doctrine\ORM\NonUniqueResultException;
use Hgabka\TaxonomyBundle\Attribute\MapTerm;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\TermRedirectException;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The term of #[MapTerm]: see the attribute.
 */
final readonly class TermValueResolver implements ValueResolverInterface
{
    public function __construct(private TermResolver $resolver)
    {
    }

    /**
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws TermRedirectException
     * @throws NonUniqueResultException
     *
     * @return iterable<Term>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $attribute = $argument->getAttributes(MapTerm::class, ArgumentMetadata::IS_INSTANCEOF)[0] ?? null;
        if (!$attribute instanceof MapTerm || !is_a((string) $argument->getType(), Term::class, true)) {
            return [];
        }

        $slug = $request->attributes->get($attribute->parameter);
        if (!is_string($slug) || '' === $slug) {
            throw new NotFoundHttpException('There is no slug in the request.');
        }

        $resolved = $this->resolver->resolve($attribute->taxonomy, $slug, $request->getLocale());
        if (null === $resolved) {
            throw new NotFoundHttpException('There is no such term.');
        }

        if ($resolved->redirect) {
            $route = $request->attributes->get('_route');
            $parameters = $request->attributes->get('_route_params');

            throw new TermRedirectException(is_string($route) ? $route : '', array_replace(is_array($parameters) ? $parameters : [], [$attribute->parameter => $resolved->canonicalSlug]), $request->query->all());
        }

        return [$resolved->term];
    }
}

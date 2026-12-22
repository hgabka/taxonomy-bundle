<?php

namespace Hgabka\TaxonomyBundle\EventListener;

use Hgabka\TaxonomyBundle\Exception\TermRedirectException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Goes to the address of the right slug of a term with a 301 (see TermRedirectException).
 */
#[AsEventListener]
final readonly class TermRedirectListener
{
    public function __construct(private UrlGeneratorInterface $urlGenerator)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof TermRedirectException) {
            return;
        }

        $event->setResponse(new RedirectResponse($this->urlGenerator->generate($exception->route, $exception->parameters + $exception->query), Response::HTTP_MOVED_PERMANENTLY));
    }
}

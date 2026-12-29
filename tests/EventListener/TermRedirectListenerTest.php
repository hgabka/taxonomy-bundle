<?php

namespace Hgabka\TaxonomyBundle\Tests\EventListener;

use Hgabka\TaxonomyBundle\EventListener\TermRedirectListener;
use Hgabka\TaxonomyBundle\Exception\TermRedirectException;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

/**
 * @coversNothing
 */
class TermRedirectListenerTest extends TestCase
{
    public function testTheRightSlugIsGoneToWithA301(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->expects(self::once())->method('generate')->with('tag', ['slug' => 'szepseg', 'page' => '2'])->willReturn('/cimke/szepseg?page=2');
        $event = $this->event(new TermRedirectException('tag', ['slug' => 'szepseg'], ['page' => '2']));

        (new TermRedirectListener($urls))($event);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/cimke/szepseg?page=2', $response->getTargetUrl());
    }

    public function testAnotherExceptionIsLeftAlone(): void
    {
        $event = $this->event(new LogicException('x'));

        (new TermRedirectListener($this->createStub(UrlGeneratorInterface::class)))($event);

        self::assertNull($event->getResponse());
    }

    private function event(Throwable $exception): ExceptionEvent
    {
        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST, $exception);
    }
}

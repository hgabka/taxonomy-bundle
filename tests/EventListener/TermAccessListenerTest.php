<?php

namespace Hgabka\TaxonomyBundle\Tests\EventListener;

use Hgabka\TaxonomyBundle\Controller\TermController;
use Hgabka\TaxonomyBundle\EventListener\TermAccessListener;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Tests\Support\RoleChecker;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @coversNothing
 */
class TermAccessListenerTest extends OrmTestCase
{
    private int $tagId;

    private int $blogId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taxonomies = new \Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry(['tags' => [], 'sections' => ['role' => 'ROLE_SECTIONS'], 'categories' => ['max_depth' => null]]);
        $this->tagId = (int) $this->term('tags', ['hu' => 'Szépség'])->getId();
        $this->blogId = (int) $this->term('sections', ['hu' => 'Blog'])->getId();
    }

    public function testATaxonomyWithoutARoleIsOpen(): void
    {
        $this->listener([])(...[$this->event(new Request(['id' => $this->tagId]))]);
        $this->listener([])(...[$this->event(new Request(['taxonomy' => 'tags']))]);

        $this->expectNotToPerformAssertions();
    }

    public function testThePageOfATermOfATaxonomyWithARoleNeedsIt(): void
    {
        $this->listener(['ROLE_SECTIONS'])(...[$this->event(new Request(['id' => $this->blogId]))]);

        $this->expectException(AccessDeniedException::class);

        $this->listener([])(...[$this->event(new Request(['id' => $this->blogId]))]);
    }

    public function testTheIdOfTheRouteIsTheSameAsTheOneOfTheQuery(): void
    {
        $request = new Request();
        $request->attributes->set('id', (string) $this->blogId);

        $this->expectException(AccessDeniedException::class);

        $this->listener([])(...[$this->event($request)]);
    }

    public function testTheTaxonomyOfThePageIsLookedAtBeforeTheRootExists(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->listener([])(...[$this->event(new Request(['taxonomy' => 'sections']))]);
    }

    public function testTheParentOfANewTermIsLookedAt(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->listener([])(...[$this->event(new Request(['parent' => $this->blogId]))]);
    }

    public function testTheMovedTermsAndTheirNewParentsAreAllLookedAt(): void
    {
        // a term of a taxonomy that is open is moved under a term of a taxonomy that has a role
        $request = new Request([], ['nodes' => [$this->tagId], 'parent' => [$this->tagId => $this->blogId]]);

        $this->expectException(AccessDeniedException::class);

        $this->listener([])(...[$this->event($request)]);
    }

    public function testTheMovedTermsOfAnOpenTaxonomyPass(): void
    {
        $other = $this->term('tags', ['hu' => 'Haj']);
        $request = new Request([], ['nodes' => [$this->tagId, $other->getId()], 'parent' => [$this->tagId => $other->getId()]]);

        $this->listener([])(...[$this->event($request)]);

        $this->expectNotToPerformAssertions();
    }

    public function testTheSuperAdminPasses(): void
    {
        $this->listener([TaxonomyAccess::SUPER_ADMIN])(...[$this->event(new Request(['id' => $this->blogId]))]);

        $this->expectNotToPerformAssertions();
    }

    public function testAnotherControllerIsLeftAlone(): void
    {
        $this->listener([])(...[$this->event(new Request(['id' => $this->blogId]), static fn () => null)]);

        $this->expectNotToPerformAssertions();
    }

    public function testAnIdThatIsNoTermIsLeftToTheController(): void
    {
        $this->listener([])(...[$this->event(new Request(['id' => '99999', 'parent' => 'abc']))]);

        $this->expectNotToPerformAssertions();
    }

    /**
     * @param list<string> $roles
     */
    private function listener(array $roles): TermAccessListener
    {
        return new TermAccessListener($this->terms, new TaxonomyAccess(new RoleChecker($roles), $this->taxonomies));
    }

    /**
     * @param null|callable $controller the controller of the request; the controller of the terms by default
     */
    private function event(Request $request, ?callable $controller = null): ControllerEvent
    {
        $controller ??= [$this->createStub(TermController::class), 'listAction'];

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), $controller, $request, HttpKernelInterface::MAIN_REQUEST);
    }
}

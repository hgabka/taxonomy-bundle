<?php

namespace Hgabka\TaxonomyBundle\Tests\EventListener;

use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\EventListener\AdminMenuListener;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Tests\Support\RoleChecker;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;
use Sonata\AdminBundle\Route\RouteGeneratorInterface;
use Sonata\AdminBundle\Security\Handler\SecurityHandlerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * @coversNothing
 */
class AdminMenuListenerTest extends OrmTestCase
{
    private TaxonomyRegistry $configured;

    /** @var list<array{string, array<string, mixed>}> the URLs of the menu the route generator was asked for */
    private array $generated = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->configured = new TaxonomyRegistry([
            'tags' => ['name' => 'taxonomy.tags'],
            'blog' => ['name' => 'taxonomy.blog', 'role' => 'ROLE_BLOG', 'max_depth' => 2, 'icon' => 'fa fa-pencil'],
            'news' => ['role' => 'ROLE_NEWS'],
        ]);
    }

    public function testTheTaxonomiesTakeThePlaceOfTheItemOfTheAdmin(): void
    {
        $menu = $this->menu();

        $this->build(['ROLE_BLOG', 'ROLE_NEWS'], $menu);

        $group = $menu->getChild(AdminMenuListener::GROUP);
        self::assertNotNull($group);
        self::assertSame(['tags', 'blog', 'news'], array_keys($group->getChildren()));
        self::assertSame('taxonomy.tags', $group->getChild('tags')?->getLabel());
        self::assertSame([['list', ['taxonomy' => 'tags']], ['list', ['taxonomy' => 'blog']], ['list', ['taxonomy' => 'news']]], $this->generated, 'every item leads to the list of its taxonomy');
    }

    public function testOnlyTheTaxonomiesOfTheUserAreInTheMenu(): void
    {
        $menu = $this->menu();

        $this->build(['ROLE_BLOG'], $menu);

        self::assertSame(['tags', 'blog'], array_keys($menu->getChild(AdminMenuListener::GROUP)?->getChildren() ?? []));
    }

    public function testEveryItemHasTheIconOfItsTaxonomy(): void
    {
        $menu = $this->menu();

        $this->build(['ROLE_BLOG', 'ROLE_NEWS'], $menu);

        $group = $menu->getChild(AdminMenuListener::GROUP);
        self::assertSame('<i class="fa fa-tags"></i>', $group?->getChild('tags')?->getExtra('icon'), 'a flat list');
        self::assertSame('<i class="fa fa-pencil"></i>', $group?->getChild('blog')?->getExtra('icon'), 'given');
        self::assertSame('<i class="fa fa-tags"></i>', $group?->getChild('news')?->getExtra('icon'));
    }

    public function testWithoutAccessToTheAdminTheMenuStaysAsItIs(): void
    {
        $menu = $this->menu();

        $this->build(['ROLE_BLOG'], $menu, false);

        self::assertSame(['hg_taxonomy.admin.term'], array_keys($menu->getChild(AdminMenuListener::GROUP)?->getChildren() ?? []));
    }

    public function testWithoutTheGroupNothingHappens(): void
    {
        $menu = new MenuFactory()->createItem('root');

        $this->build(['ROLE_BLOG'], $menu);

        self::assertCount(0, $menu->getChildren());
    }

    public function testTheTaxonomyOfThePageIsTheCurrentItem(): void
    {
        $menu = $this->menu();
        $request = new Request(['taxonomy' => 'blog']);
        $request->attributes->set('_sonata_admin', 'hg_taxonomy.admin.term');

        $this->build(['ROLE_BLOG'], $menu, true, $request);

        $group = $menu->getChild(AdminMenuListener::GROUP);
        self::assertTrue($group?->getChild('blog')?->isCurrent());
        self::assertNotTrue($group?->getChild('tags')?->isCurrent());
    }

    public function testTheTaxonomyOfTheTermOfThePageIsTheCurrentItem(): void
    {
        $term = $this->term('tags', ['hu' => 'Szépség']);
        $menu = $this->menu();
        $request = new Request(['id' => $term->getId()]);
        $request->attributes->set('_sonata_admin', 'hg_taxonomy.admin.term');

        $this->build([], $menu, true, $request);

        self::assertTrue($menu->getChild(AdminMenuListener::GROUP)?->getChild('tags')?->isCurrent());
    }

    public function testAnotherAdminsPageMarksNothing(): void
    {
        $menu = $this->menu();
        $request = new Request(['taxonomy' => 'tags']);
        $request->attributes->set('_sonata_admin', 'some.other.admin');

        $this->build([], $menu, true, $request);

        self::assertNotTrue($menu->getChild(AdminMenuListener::GROUP)?->getChild('tags')?->isCurrent());
    }

    public function testTheDashboardCardLeadsToTheTaxonomiesOfTheUser(): void
    {
        $admin = $this->admin(true, $this->access(['ROLE_BLOG']));

        $actions = $admin->getDashboardActions();

        self::assertSame(['tags', 'blog'], array_keys($actions), 'the "new" and "list" buttons are gone');
        self::assertSame('/term/list?taxonomy=blog', $actions['blog']['url']);
        self::assertSame('taxonomy.blog', $actions['blog']['label']);
        self::assertSame('fa fa-pencil', $actions['blog']['icon']);
        self::assertSame('messages', $actions['blog']['translation_domain']);
    }

    public function testTheDashboardCardIsEmptyWithoutAccessToTheAdmin(): void
    {
        self::assertSame([], $this->admin(false, $this->access(['ROLE_BLOG']))->getDashboardActions());
    }

    private function admin(bool $granted, ?TaxonomyAccess $access = null): TermAdmin
    {
        // hasAccess() and generateMenuUrl() are final: a real admin, with a handler that allows (or not) and a route generator
        $security = $this->createStub(SecurityHandlerInterface::class);
        $security->method('isGranted')->willReturn($granted);
        $routes = $this->createStub(RouteGeneratorInterface::class);
        $routes->method('generateMenuUrl')->willReturnCallback(function ($admin, string $name, array $parameters): array {
            $this->generated[] = [$name, $parameters];

            return ['route' => 'admin_term_' . $name, 'routeParameters' => $parameters, 'routeAbsolute' => false];
        });
        $routes->method('generateUrl')->willReturnCallback(static fn ($admin, string $name, array $parameters): string => '/term/' . $name . '?taxonomy=' . ($parameters['taxonomy'] ?? ''));
        $routes->method('hasAdminRoute')->willReturn(false);

        $admin = new TermAdmin();
        $admin->setSecurityHandler($security);
        $admin->setRouteGenerator($routes);
        $admin->setTaxonomyAccess($access ?? $this->access([]));

        return $admin;
    }

    /**
     * @param list<string> $roles
     */
    private function access(array $roles): TaxonomyAccess
    {
        return new TaxonomyAccess(new RoleChecker($roles), $this->configured);
    }

    private function menu(): ItemInterface
    {
        $menu = new MenuFactory()->createItem('root');
        $menu->addChild(AdminMenuListener::GROUP)->addChild('hg_taxonomy.admin.term');

        return $menu;
    }

    /**
     * @param list<string> $roles
     */
    private function build(array $roles, ItemInterface $menu, bool $granted = true, ?Request $request = null): void
    {
        $access = $this->access($roles);
        $requests = new RequestStack();
        if (null !== $request) {
            $requests->push($request);
        }

        new AdminMenuListener($this->admin($granted, $access), $access, $this->terms, $requests, new IdentityTranslator())
            ->addMenuItems(new ConfigureMenuEvent(new MenuFactory(), $menu))
        ;
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Tests\Security;

use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Tests\Support\RoleChecker;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class TaxonomyAccessTest extends TestCase
{
    public function testATaxonomyWithoutARoleIsForEveryone(): void
    {
        self::assertTrue($this->access([])->canAccess('tags'), 'the roles of the admin decide, not this');
    }

    public function testATaxonomyWithARoleNeedsIt(): void
    {
        $access = $this->access(['ROLE_BLOG']);

        self::assertTrue($access->canAccess('blog'));
        self::assertFalse($access->canAccess('news'));
        self::assertTrue($access->canAccess('tags'));
    }

    public function testAnUnknownTaxonomyIsNobodys(): void
    {
        self::assertFalse($this->access([TaxonomyAccess::SUPER_ADMIN])->canAccess('nothing'));
    }

    public function testTheSuperAdminMayDoAll(): void
    {
        $access = $this->access([TaxonomyAccess::SUPER_ADMIN]);

        self::assertTrue($access->canAccess('blog'));
        self::assertTrue($access->canAccess('news'));
    }

    public function testTheAccessibleTaxonomiesAreInTheOrderOfTheConfiguration(): void
    {
        self::assertSame(['tags', 'news'], array_keys($this->access(['ROLE_NEWS'])->accessible()));
        self::assertSame(['tags'], array_keys($this->access([])->accessible()));
        self::assertSame(['tags', 'blog', 'news'], array_keys($this->access(['ROLE_BLOG', 'ROLE_NEWS'])->accessible()));
    }

    /**
     * @param list<string> $roles
     */
    private function access(array $roles): TaxonomyAccess
    {
        return new TaxonomyAccess(
            new RoleChecker($roles),
            new TaxonomyRegistry(['tags' => [], 'blog' => ['role' => 'ROLE_BLOG'], 'news' => ['role' => 'ROLE_NEWS']]),
        );
    }
}

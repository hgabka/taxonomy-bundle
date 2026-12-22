<?php

namespace Hgabka\TaxonomyBundle\Tests\Support;

use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * A user who has the given roles, nothing else (no hierarchy).
 */
final readonly class RoleChecker implements AuthorizationCheckerInterface
{
    /**
     * @param list<string> $roles
     */
    public function __construct(private array $roles = [])
    {
    }

    public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
    {
        return in_array($attribute, $this->roles, true);
    }
}

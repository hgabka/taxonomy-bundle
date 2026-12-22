<?php

namespace Hgabka\TaxonomyBundle\Security;

use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The role of a taxonomy (the role key of its configuration) is a further condition on top of the roles of the Sonata
 * admin of the terms (ROLE_..._TERM_LIST, _EDIT, _CREATE, ...): whoever may edit terms at all may edit the terms of a
 * taxonomy that has no role of its own, and the ones of a taxonomy with a role only if the user has that role too.
 * ROLE_SUPER_ADMIN may do all.
 */
final readonly class TaxonomyAccess
{
    public const string SUPER_ADMIN = 'ROLE_SUPER_ADMIN';

    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private TaxonomyRegistry $taxonomies,
    ) {
    }

    /**
     * May the user work with the terms of the taxonomy (see them in the menu, edit them)? An unknown taxonomy is
     * nobody's.
     *
     * @throws UnknownTaxonomyException
     */
    public function canAccess(string $taxonomy): bool
    {
        if (!$this->taxonomies->has($taxonomy)) {
            return false;
        }

        $role = $this->taxonomies->get($taxonomy)->getRole();

        return null === $role || $this->authorizationChecker->isGranted(self::SUPER_ADMIN) || $this->authorizationChecker->isGranted($role);
    }

    /**
     * The taxonomies the user may work with, in the order of the configuration (for the menu).
     *
     * @throws UnknownTaxonomyException
     *
     * @return array<string, TaxonomyDefinition>
     */
    public function accessible(): array
    {
        return array_filter($this->taxonomies->all(), fn (TaxonomyDefinition $taxonomy): bool => $this->canAccess($taxonomy->getCode()));
    }
}

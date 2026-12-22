<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

use InvalidArgumentException;

/**
 * One configured taxonomy: its terms live in their own tree.
 *
 * The depth of the tree: the hidden root of the tree is level 0, the top level of the visible terms is level 1.
 * max_depth 1 is a flat list (tags), 2 allows one level of children, null is unlimited.
 */
final readonly class TaxonomyDefinition
{
    public const string CODE_PATTERN = '/^[a-z][a-z0-9_]*$/';

    public const string FLAT_ICON = 'fa fa-tags';

    public const string TREE_ICON = 'fa fa-sitemap';

    private string $icon;

    /**
     * @param string      $code        the identifier the fields and the routes refer to (lower case, digits, underscore)
     * @param string      $name        translation key of the name
     * @param null|int    $maxDepth    the number of the levels of the visible terms, null: unlimited
     * @param bool        $allowCreate the default of the fields: may the editor create a new term on the fly
     * @param null|string $icon        CSS classes of the icon; empty: by the depth (a tag or a sitemap)
     * @param null|string $role        a role the user needs besides the roles of the admin to work with the terms; empty: none
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        private string $code,
        private string $name,
        private ?int $maxDepth = 1,
        private bool $allowCreate = false,
        ?string $icon = null,
        private ?string $role = null,
    ) {
        if (1 !== preg_match(self::CODE_PATTERN, $code)) {
            throw new InvalidArgumentException(sprintf('The code of a taxonomy is lower case letters, digits and underscores, starting with a letter: "%s".', $code));
        }

        if (null !== $maxDepth && $maxDepth < 1) {
            throw new InvalidArgumentException(sprintf('The max_depth of the taxonomy "%s" is at least 1 (flat) or null (unlimited), "%d" given.', $code, $maxDepth));
        }

        $this->icon = null !== $icon && '' !== $icon ? $icon : (1 === $maxDepth ? self::FLAT_ICON : self::TREE_ICON);
    }

    /**
     * @param array<string, mixed> $config an item of hgabka_taxonomy.taxonomies
     *
     * @throws InvalidArgumentException
     */
    public static function fromConfig(string $code, array $config): self
    {
        $name = $config['name'] ?? null;
        $maxDepth = array_key_exists('max_depth', $config) ? $config['max_depth'] : 1;
        $icon = $config['icon'] ?? null;
        $role = $config['role'] ?? null;

        return new self(
            $code,
            is_string($name) && '' !== $name ? $name : 'taxonomy.' . $code,
            is_int($maxDepth) ? $maxDepth : null,
            (bool) ($config['allow_create'] ?? false),
            is_string($icon) ? $icon : null,
            is_string($role) && '' !== $role ? $role : null,
        );
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getMaxDepth(): ?int
    {
        return $this->maxDepth;
    }

    public function isAllowCreate(): bool
    {
        return $this->allowCreate;
    }

    public function getIcon(): string
    {
        return $this->icon;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    /**
     * A flat list: every term is a direct child of the hidden root.
     */
    public function isFlat(): bool
    {
        return 1 === $this->maxDepth;
    }

    public function isHierarchical(): bool
    {
        return !$this->isFlat();
    }

    public function isUnlimited(): bool
    {
        return null === $this->maxDepth;
    }

    /**
     * May a term be on this level of the tree (the hidden root is level 0, so the top level is 1)?
     */
    public function allowsLevel(int $level): bool
    {
        return $level >= 1 && (null === $this->maxDepth || $level <= $this->maxDepth);
    }

    /**
     * May a term of this level have children?
     */
    public function canHaveChildrenAt(int $level): bool
    {
        return null === $this->maxDepth || $level < $this->maxDepth;
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Validator\Constraint;

use Attribute;
use InvalidArgumentException;
use Symfony\Component\Validator\Constraint;

/**
 * Marks a field of an entity that holds terms of a taxonomy (an association to Term: one term or many), and checks
 * the terms wherever the validator runs: they are of the taxonomy, not more than the limit, leaves if asked, never the
 * hidden root. The forms, the editors and the API read the settings from here as well.
 *
 *     #[ORM\ManyToMany(targetEntity: Term::class)]
 *     #[TermField(taxonomy: 'blog_topic', max: 5, allowCreate: true)]
 *     private Collection $topics;
 *
 * Whether the field holds one term or many comes from the association, not from here.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class TermField extends Constraint
{
    public string $wrongTaxonomyMessage = 'hg_taxonomy.validation.wrong_taxonomy';

    public string $tooManyMessage = 'hg_taxonomy.validation.too_many';

    public string $notLeafMessage = 'hg_taxonomy.validation.not_leaf';

    public string $rootMessage = 'hg_taxonomy.validation.root';

    /**
     * @param string        $taxonomy    the code of the taxonomy (hgabka_taxonomy.taxonomies)
     * @param null|int      $max         the most terms the field may hold, null: no limit (only for a field of many terms)
     * @param null|bool     $allowCreate may the editor create new terms on the fly; null: the setting of the taxonomy
     * @param bool          $onlyLeaves  only terms with no children may be chosen
     * @param null|string[] $groups
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $taxonomy,
        public ?int $max = null,
        public ?bool $allowCreate = null,
        public bool $onlyLeaves = false,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        if (null !== $max && $max < 1) {
            throw new InvalidArgumentException(sprintf('The max of a TermField is at least 1 or null, "%d" given.', $max));
        }

        parent::__construct(null, $groups, $payload);
    }
}

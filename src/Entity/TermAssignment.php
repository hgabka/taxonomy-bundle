<?php

namespace Hgabka\TaxonomyBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A term of an entity that cannot have a term field of its own (an entity of another bundle, as the media): the entity is
 * named by its class and its id, the field by its name (see the external_fields configuration). The term has a real
 * foreign key (the assignment goes with the term), the entity has none: the assignments of an entity that is removed are
 * removed with it by the TermAssignmentListener.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_taxonomy_term_assignment')]
#[ORM\UniqueConstraint(name: 'uniq_taxonomy_assignment', columns: ['target_class', 'target_id', 'field', 'term_id'])]
#[ORM\Index(name: 'idx_taxonomy_assignment_target', columns: ['target_class', 'field', 'target_id'])]
class TermAssignment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param class-string $targetClass the entity (the class, not a proxy)
     * @param string       $targetId    the id of the entity (as text: the ids of the entities are numbers, uuids, ...)
     * @param string       $field       the name of the field (external_fields)
     */
    public function __construct(
        #[ORM\Column(name: 'target_class', length: 190)]
        private string $targetClass,
        #[ORM\Column(name: 'target_id', length: 64)]
        private string $targetId,
        #[ORM\Column(length: 64)]
        private string $field,
        #[ORM\ManyToOne(targetEntity: Term::class)]
        #[ORM\JoinColumn(name: 'term_id', nullable: false, onDelete: 'CASCADE')]
        private Term $term,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return class-string
     */
    public function getTargetClass(): string
    {
        /** @var class-string $class */
        $class = $this->targetClass;

        return $class;
    }

    public function getTargetId(): string
    {
        return $this->targetId;
    }

    public function getField(): string
    {
        return $this->field;
    }

    public function getTerm(): Term
    {
        return $this->term;
    }

    public function setTerm(Term $term): static
    {
        $this->term = $term;

        return $this;
    }
}

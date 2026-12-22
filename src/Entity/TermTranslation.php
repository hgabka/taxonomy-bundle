<?php

namespace Hgabka\TaxonomyBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\Doctrine\Translatable\Annotation as Hgabka;
use Hgabka\Doctrine\Translatable\Entity\TranslationTrait;
use Hgabka\Doctrine\Translatable\TranslationInterface;
use Hgabka\TaxonomyBundle\Validator\Constraint\UniqueTermSlug;

/**
 * The title and the slug of a term in a language. The slug is unique in a taxonomy and a language (the code of the
 * taxonomy is copied here for the unique index), empty slugs are null so that they do not collide.
 *
 * @implements TranslationInterface<Term>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_taxonomy_term_translation')]
#[ORM\UniqueConstraint(name: 'uniq_taxonomy_term_slug', columns: ['taxonomy', 'locale', 'slug'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueTermSlug]
class TermTranslation implements TranslationInterface
{
    /**
     * @use TranslationTrait<Term>
     */
    use TranslationTrait;

    #[ORM\Column(length: 255, nullable: true)]
    protected ?string $title = null;

    #[ORM\Column(length: 190, nullable: true)]
    protected ?string $slug = null;

    /** a copy of the taxonomy of the term, for the unique index of the slug */
    #[ORM\Column(length: 64)]
    protected string $taxonomy = '';

    #[Hgabka\Translatable(targetEntity: Term::class)]
    protected ?Term $translatable = null;

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $title = null === $title ? null : trim($title);
        $this->title = '' === $title ? null : $title;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $slug = null === $slug ? null : trim($slug);
        $this->slug = '' === $slug ? null : $slug;

        return $this;
    }

    public function getTaxonomy(): string
    {
        return $this->taxonomy;
    }

    /**
     * Without a title and a slug the translation is empty (the copied taxonomy does not count): the admin form drops it.
     */
    public function isEmpty(): bool
    {
        return null === $this->title && null === $this->slug;
    }

    #[ORM\PrePersist]
    public function copyTaxonomy(): void
    {
        if (null !== $this->translatable) {
            $this->taxonomy = $this->translatable->getTaxonomy();
        }
    }
}

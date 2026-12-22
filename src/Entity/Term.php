<?php

namespace Hgabka\TaxonomyBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Hgabka\Doctrine\Translatable\Annotation as Hgabka;
use Hgabka\Doctrine\Translatable\TranslatableInterface;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermDepth;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermTitled;
use Hgabka\UtilsBundle\Entity\AbstractNestedTreeEntity;
use Hgabka\UtilsBundle\Traits\NestedTreeFieldsTrait;
use Hgabka\UtilsBundle\Traits\TranslatableTrait;
use Override;
use RuntimeException;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A term (a category, a tag) of a taxonomy. The terms of a taxonomy are a tree of their own: under a hidden root term
 * (the one without a parent, it has no title and no translation) the visible terms are on level 1 and below.
 *
 * A term exists in a language if it has a title in it: there is no fallback to another language, a term may exist in
 * English only. Offline terms are as if they were not there, together with all their descendants.
 *
 * @implements TranslatableInterface<TermTranslation>
 */
#[ORM\Entity(repositoryClass: TermRepository::class)]
#[ORM\Table(name: 'hg_taxonomy_term')]
#[ORM\Index(name: 'idx_taxonomy_term_taxonomy', columns: ['taxonomy'])]
#[ORM\Index(name: 'idx_taxonomy_term_online', columns: ['taxonomy', 'online'])]
#[Gedmo\Tree(type: 'nested')]
#[TermDepth]
#[TermTitled]
class Term extends AbstractNestedTreeEntity implements TranslatableInterface
{
    use NestedTreeFieldsTrait {
        NestedTreeFieldsTrait::__construct as private constructTree;
    }

    /**
     * @use TranslatableTrait<TermTranslation>
     */
    use TranslatableTrait;

    /**
     * @var Collection<int|string, TermTranslation>
     */
    #[Hgabka\Translations(targetEntity: TermTranslation::class)]
    #[Assert\Valid]
    protected Collection $translations;

    /** the configuration of the taxonomy (not saved: it is given to the term when it is loaded or made) */
    private ?TaxonomyDefinition $definition = null;

    /** the code of the taxonomy (hgabka_taxonomy.taxonomies), the same on every term of a tree, never changed */
    #[ORM\Column(length: 64)]
    private string $taxonomy;

    #[ORM\Column(options: ['default' => true])]
    private bool $online = true;

    public function __construct(string $taxonomy)
    {
        $this->constructTree();
        $this->translations = new ArrayCollection();
        $this->taxonomy = $taxonomy;
    }

    public function __toString(): string
    {
        $title = $this->getAnyTitle();
        if (null !== $title) {
            return $title;
        }

        // the hidden root has no title: it is shown by the code of its taxonomy
        return $this->isRoot() ? $this->taxonomy : '#' . ($this->id ?? '?');
    }

    public static function getTranslationEntityClass(): string
    {
        return TermTranslation::class;
    }

    public function setDefinition(?TaxonomyDefinition $definition): static
    {
        $this->definition = $definition;

        return $this;
    }

    /**
     * May the term have children: the taxonomy allows one more level below it (the hidden root, level 0, always may: its
     * children are the top level). A term that does not know its taxonomy (it is not configured any more) may.
     */
    #[Override]
    public function canHaveChildren(): bool
    {
        return null === $this->definition || $this->definition->canHaveChildrenAt($this->getLevel() ?? 0);
    }

    public function getTaxonomy(): string
    {
        return $this->taxonomy;
    }

    public function isOnline(): bool
    {
        return $this->online;
    }

    public function setOnline(bool $online): static
    {
        $this->online = $online;

        return $this;
    }

    /**
     * The translation of a language without making one (translate() does): null if the term has none in it.
     */
    public function findTranslation(?string $locale = null): ?TermTranslation
    {
        $locale ??= $this->getCurrentLocale();

        return null === $locale ? null : ($this->translations->get($locale) ?? null);
    }

    /**
     * The title in a language, null if the term does not exist in it.
     */
    public function getTitle(?string $locale = null): ?string
    {
        $title = $this->findTranslation($locale)?->getTitle();

        return '' === $title ? null : $title;
    }

    /**
     * @throws RuntimeException
     */
    public function setTitle(?string $title, ?string $locale = null): static
    {
        $this->translate($locale)->setTitle($title);

        return $this;
    }

    /**
     * The slug in a language, null if the term has none in it.
     */
    public function getSlug(?string $locale = null): ?string
    {
        $slug = $this->findTranslation($locale)?->getSlug();

        return '' === $slug ? null : $slug;
    }

    /**
     * @throws RuntimeException
     */
    public function setSlug(?string $slug, ?string $locale = null): static
    {
        $this->translate($locale)->setSlug($slug);

        return $this;
    }

    /**
     * Does the term exist in this language (is there a title in it)?
     */
    public function hasTitle(string $locale): bool
    {
        return null !== $this->getTitle($locale);
    }

    /**
     * The languages the term exists in.
     *
     * @return list<string>
     */
    public function getLocales(): array
    {
        $locales = [];
        foreach ($this->translations as $locale => $translation) {
            if (null !== $translation->getTitle() && '' !== $translation->getTitle()) {
                $locales[] = (string) $locale;
            }
        }

        return $locales;
    }

    /**
     * The title in the language, else the first one the term has: only for the places that must show something (the
     * admin), the site does not fall back to another language.
     */
    public function getAnyTitle(?string $locale = null): ?string
    {
        $title = $this->getTitle($locale);
        if (null !== $title) {
            return $title;
        }

        foreach ($this->getLocales() as $other) {
            return $this->getTitle($other);
        }

        return null;
    }

    /**
     * Is the term there for the site: it is online and so are all its ancestors? (The query for lists is
     * TermRepository::onlyVisible(), this is for a term that is loaded already.)
     */
    public function isEffectivelyOnline(): bool
    {
        for ($term = $this; null !== $term && !$term->isRoot(); $term = $term->getParent()) {
            if (!$term->isOnline()) {
                return false;
            }
        }

        return true;
    }

    /**
     * The titles from the top of the tree to the term ("Parfüm › Női"), without the hidden root: it tells two terms
     * of the same title apart.
     */
    public function getPath(string $separator = ' › ', ?string $locale = null): string
    {
        $titles = [];
        for ($term = $this; null !== $term && !$term->isRoot(); $term = $term->getParent()) {
            array_unshift($titles, $term->getAnyTitle($locale) ?? '#' . ($term->getId() ?? '?'));
        }

        return implode($separator, $titles);
    }

    /**
     * The label in the lists of the choosers: the title indented by the level (the top level is not indented).
     */
    public function getOptionLabel(string $textIndent = '-'): string
    {
        $indent = str_repeat($textIndent, max(0, ($this->getLevel() ?? 1) - 1));

        return trim($indent . ' ' . ($this->getAnyTitle() ?? '#' . ($this->id ?? '?')));
    }
}

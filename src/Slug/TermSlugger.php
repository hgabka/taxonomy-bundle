<?php

namespace Hgabka\TaxonomyBundle\Slug;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermTranslation;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use RuntimeException;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Makes the slugs of the terms from their titles, a slug for every language the term has a title in. The slug is
 * unique in a taxonomy and a language: a taken one gets -2, -3, ... A slug that is there already is never changed
 * (the URLs must stay), only an editor changes it.
 */
readonly class TermSlugger
{
    public const int MAX_LENGTH = 190;

    public const string EMPTY = 'term';

    private SluggerInterface $slugger;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TermRepository $terms,
        ?SluggerInterface $slugger = null,
    ) {
        $this->slugger = $slugger ?? new AsciiSlugger();
    }

    /**
     * The slug of a title (lower case, ASCII, dashes), not looking at whether it is taken.
     */
    public function slugify(string $title, string $locale): string
    {
        $slug = $this->slugger->slug($title, '-', $locale)->lower()->toString();
        $slug = trim(substr($slug, 0, self::MAX_LENGTH), '-');

        return '' === $slug ? self::EMPTY : $slug;
    }

    /**
     * A free slug for the title in the taxonomy and the language: the slug of the title, with -2, -3 if it is taken
     * (by another term than the given one).
     *
     * @param array<string, Term> $claimed the slugs given in the same run that are not in the database yet, by claimKey()
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function unique(string $title, string $taxonomy, string $locale, ?Term $term = null, array $claimed = []): string
    {
        $base = $this->slugify($title, $locale);
        $slug = $base;
        for ($i = 2; $this->isTaken($taxonomy, $locale, $slug, $term, $claimed); ++$i) {
            $suffix = '-' . $i;
            $slug = substr($base, 0, self::MAX_LENGTH - strlen($suffix)) . $suffix;
        }

        return $slug;
    }

    /**
     * Gives a slug to the languages of the term that have a title and no slug. Returns how many it made.
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws RuntimeException
     */
    public function fill(Term $term): int
    {
        return $this->fillMany([$term]);
    }

    /**
     * The same for many terms: the slugs they get in this run do not collide with each other either, even though none
     * of them is in the database yet.
     *
     * @param iterable<Term> $terms
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws RuntimeException
     */
    public function fillMany(iterable $terms): int
    {
        $claimed = [];
        $made = 0;
        foreach ($terms as $term) {
            foreach ($term->getLocales() as $locale) {
                $title = $term->getTitle($locale);
                if (null === $title || null !== $term->getSlug($locale)) {
                    continue;
                }

                $slug = $this->unique($title, $term->getTaxonomy(), $locale, $term, $claimed);
                $term->setSlug($slug, $locale);
                $claimed[self::claimKey($term->getTaxonomy(), $locale, $slug)] = $term;
                ++$made;
            }
        }

        return $made;
    }

    public static function claimKey(string $taxonomy, string $locale, string $slug): string
    {
        return $taxonomy . '|' . $locale . '|' . $slug;
    }

    /**
     * Is the slug taken in the taxonomy and the language by another term: in the database, by a translation that is
     * not flushed yet, or in the claims of the run.
     *
     * @param array<string, Term> $claimed
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function isTaken(string $taxonomy, string $locale, string $slug, ?Term $except = null, array $claimed = []): bool
    {
        $claim = $claimed[self::claimKey($taxonomy, $locale, $slug)] ?? null;
        if (null !== $claim && $claim !== $except) {
            return true;
        }

        if ($this->terms->isSlugTaken($taxonomy, $locale, $slug, $except)) {
            return true;
        }

        foreach ($this->em->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if (!$entity instanceof TermTranslation || $entity->getLocale() !== $locale || $entity->getSlug() !== $slug) {
                continue;
            }

            $other = $entity->getTranslatable();
            if ($other instanceof Term && $other->getTaxonomy() === $taxonomy && $other !== $except) {
                return true;
            }
        }

        return false;
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Slug\TermSlugger;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The terms an editor types into a field that allows new ones (the tags): the term of the title if there is one in the
 * taxonomy (the same title, whatever the case and the accents), else a new one under the root of the taxonomy.
 *
 * A new term is persisted, not flushed: it is saved with the entity that has it, and not at all when the form is
 * refused. Its slug is made when it is saved (TermSlugListener). The title is in the language of the request, or in
 * the first language of the project when the editor works in one that the project does not have.
 */
final readonly class TermCreator
{
    public const int TITLE_LENGTH = 255;

    public function __construct(
        private TermRepository $terms,
        private TermSlugger $slugger,
        private EntityManagerInterface $em,
        private HgabkaUtils $utils,
        private RequestStack $requests,
    ) {
    }

    /**
     * Can the text be the title of a term: it has a letter or a digit, and fits.
     */
    public function isTitle(string $title): bool
    {
        return 1 === preg_match('/[\p{L}\p{N}]/u', $title) && mb_strlen($title) <= self::TITLE_LENGTH;
    }

    /**
     * The terms of the titles, in the order of the titles, each once: the one that is there already, or a new one.
     *
     * @param list<string> $titles
     *
     * @throws UnknownTaxonomyException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ParameterNotFoundException
     * @throws RuntimeException
     *
     * @return list<Term>
     */
    public function resolve(string $taxonomy, array $titles): array
    {
        $locale = $this->locale();

        // what is in the taxonomy already, by its titles (in any language) made plain
        $known = [];
        foreach ($this->terms->findByTaxonomy($taxonomy, null, false) as $term) {
            foreach ($term->getLocales() as $termLocale) {
                $title = $term->getTitle($termLocale);
                if (null !== $title) {
                    $known[$this->plain($title, $termLocale)] ??= $term;
                }
            }
        }

        $found = [];
        $root = null;
        foreach ($titles as $title) {
            $title = trim($title);
            if (!$this->isTitle($title)) {
                continue;
            }

            $key = $this->plain($title, $locale);
            if (!isset($known[$key])) {
                $root ??= $this->terms->getOrCreateRoot($taxonomy);
                $term = new Term($taxonomy);
                $term->setTitle($title, $locale)->setParent($root);
                $this->em->persist($term);
                $known[$key] = $term;
            }

            if (!in_array($known[$key], $found, true)) {
                $found[] = $known[$key];
            }
        }

        return $found;
    }

    /**
     * The language of the title of a new term.
     *
     * @throws ParameterNotFoundException
     */
    public function locale(): string
    {
        $available = $this->utils->getAvailableLocales();
        $locale = $this->requests->getCurrentRequest()?->getLocale();

        return null !== $locale && in_array($locale, $available, true) ? $locale : ($available[0] ?? 'hu');
    }

    private function plain(string $title, string $locale): string
    {
        return $this->slugger->slugify($title, $locale);
    }
}

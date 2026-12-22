<?php

namespace Hgabka\TaxonomyBundle\Form;

/**
 * The titles an editor typed into a field that allows new terms, from the submitted values (where they are taken out
 * of the choice list's way) to the end of the submit (where they become terms).
 */
final class TypedTitles
{
    /** @var list<string> */
    private array $titles = [];

    /**
     * @param list<string> $titles
     */
    public function put(array $titles): void
    {
        $this->titles = $titles;
    }

    /**
     * The titles, and nothing is left.
     *
     * @return list<string>
     */
    public function take(): array
    {
        $titles = $this->titles;
        $this->titles = [];

        return $titles;
    }
}

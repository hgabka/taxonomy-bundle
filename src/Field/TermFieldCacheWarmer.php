<?php

namespace Hgabka\TaxonomyBundle\Field;

use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

/**
 * Checks the term fields of the project when the cache is warmed up (cache:clear, cache:warmup of a deploy): a
 * #[TermField] to a taxonomy that is not configured, or on a property that cannot hold terms, stops the deploy, and
 * does not wait for the day an editor opens the form.
 */
final readonly class TermFieldCacheWarmer implements CacheWarmerInterface
{
    public function __construct(private TermFieldMetadataProvider $fields)
    {
    }

    public function isOptional(): bool
    {
        return false;
    }

    /**
     * @throws InvalidTermFieldException
     * @throws InvalidArgumentException
     *
     * @return list<string>
     */
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        $problems = $this->fields->problems();
        if ([] !== $problems) {
            throw new InvalidTermFieldException("The term fields of the project are not right:\n- " . implode("\n- ", $problems));
        }

        return [];
    }
}

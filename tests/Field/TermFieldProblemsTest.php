<?php

namespace Hgabka\TaxonomyBundle\Tests\Field;

use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Field\TermFieldCacheWarmer;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Invalid\MaxOnSinglePost;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Invalid\NotAnAssociationPost;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Invalid\UnknownTaxonomyPost;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Invalid\WrongTargetPost;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

/**
 * Term fields that cannot work: the provider names each, the warmer stops the deploy.
 *
 * @coversNothing
 */
class TermFieldProblemsTest extends OrmTestCase
{
    public function testEveryProblemIsListedWithItsField(): void
    {
        $problems = $this->fields->problems();

        self::assertCount(4, $problems);
        $all = implode("\n", $problems);
        self::assertStringContainsString(UnknownTaxonomyPost::class . '::term: the taxonomy "nothing"', $all);
        self::assertStringContainsString('Known taxonomies: tags, sections, categories', $all);
        self::assertStringContainsString(NotAnAssociationPost::class . '::label: #[TermField] is on a property that is not an association', $all);
        self::assertStringContainsString(WrongTargetPost::class . '::post: #[TermField] is on an association to', $all);
        self::assertStringContainsString(MaxOnSinglePost::class . '::term: the max of #[TermField] is for a field of many terms', $all);
    }

    public function testAClassWithAProblemRefusesToTellItsFields(): void
    {
        $this->expectException(InvalidTermFieldException::class);
        $this->expectExceptionMessage('the taxonomy "nothing"');

        $this->fields->getFields(UnknownTaxonomyPost::class);
    }

    public function testTheValidEntitiesStillWorkBesideThem(): void
    {
        self::assertNotSame([], $this->fields->all());
        self::assertArrayNotHasKey(UnknownTaxonomyPost::class, $this->fields->all());
    }

    public function testTheWarmerStopsTheDeployWithAllTheProblems(): void
    {
        $warmer = new TermFieldCacheWarmer($this->fields);

        self::assertFalse($warmer->isOptional(), 'it runs on every deploy');

        $this->expectException(InvalidTermFieldException::class);
        $this->expectExceptionMessage('The term fields of the project are not right');

        $warmer->warmUp('/tmp');
    }

    protected function entityPaths(): array
    {
        return [...parent::entityPaths(), __DIR__ . '/../Fixtures/Invalid'];
    }
}

<?php

namespace Hgabka\TaxonomyBundle\Tests\Field;

use Hgabka\TaxonomyBundle\Field\TermFieldCacheWarmer;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;

class TermFieldCacheWarmerTest extends OrmTestCase
{
    public function testAProjectWithGoodTermFieldsWarmsUpAndPreloadsNothing(): void
    {
        self::assertSame([], new TermFieldCacheWarmer($this->fields)->warmUp('/tmp'));
    }
}

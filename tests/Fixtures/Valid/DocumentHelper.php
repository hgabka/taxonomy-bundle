<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Valid;

/**
 * What the form of the media is made on: not the entity, a helper object that holds it.
 */
class DocumentHelper
{
    public string $title = '';

    public function __construct(private readonly Document $document)
    {
        $this->title = $document->title;
    }

    public function getDocument(): Document
    {
        return $this->document;
    }
}

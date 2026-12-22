<?php

namespace Hgabka\TaxonomyBundle\EventListener;

use Hgabka\TaxonomyBundle\Api\TermSerializer;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use InvalidArgumentException;

/**
 * Puts the terms of a page into its headless API form (the "terms" key): a page class that has #[TermField] fields gets
 * {field: the terms (a list, or one term or null for a field of one term)}. It is registered when the node bundle is
 * there and the api.page_terms configuration is on; it listens to the PageNormalizeEvent of the node bundle, which it
 * does not need to know (it only reads what the event gives).
 */
final readonly class PageTermsApiListener
{
    public function __construct(
        private TermFieldMetadataProvider $fields,
        private TermSerializer $serializer,
    ) {
    }

    /**
     * @param object $event the PageNormalizeEvent of the node bundle
     *
     * @throws InvalidTermFieldException
     * @throws InvalidArgumentException
     */
    public function onNormalize(object $event): void
    {
        if (!method_exists($event, 'getPage') || !method_exists($event, 'getLocale') || !method_exists($event, 'getData') || !method_exists($event, 'setData')) {
            return;
        }

        $page = $event->getPage();
        $locale = $event->getLocale();
        if (!is_object($page) || !is_string($locale)) {
            return;
        }

        // a page that is a proxy has the fields of its class
        $class = get_parent_class($page) && $page instanceof \Doctrine\Persistence\Proxy ? get_parent_class($page) : $page::class;
        $fields = $this->fields->getFields($class);
        if ([] === $fields) {
            return;
        }

        $terms = [];
        foreach (array_keys($fields) as $field) {
            $terms[$field] = $this->serializer->serializeFor($page, $field, $locale);
        }

        $data = $event->getData();
        if (is_array($data)) {
            $data['terms'] = $terms;
            $event->setData($data);
        }
    }
}

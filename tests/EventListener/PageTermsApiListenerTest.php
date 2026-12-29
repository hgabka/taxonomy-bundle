<?php

namespace Hgabka\TaxonomyBundle\Tests\EventListener;

use Hgabka\TaxonomyBundle\Api\TermSerializer;
use Hgabka\TaxonomyBundle\EventListener\PageTermsApiListener;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use stdClass;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * @coversNothing
 */
class PageTermsApiListenerTest extends OrmTestCase
{
    public function testAPageWithTermFieldsGetsTheTermsKey(): void
    {
        $post = new Post();
        $post->setMainCategory($this->term('categories', ['hu' => 'Parfüm']));
        $post->getTopics()->add($this->term('tags', ['hu' => 'Szépség']));
        $this->em->persist($post);
        $this->em->flush();
        $event = $this->event($post);

        $this->listener()->onNormalize($event);

        $data = $event->getData();
        self::assertSame('Egy', $data['title'], 'what was there stays');
        self::assertSame(['mainCategory', 'topics', 'related'], array_keys($data['terms']));
        self::assertSame('Parfüm', $data['terms']['mainCategory']['title'], 'a field of one term: the term');
        self::assertSame(['Szépség'], array_column($data['terms']['topics'], 'title'));
        self::assertSame([], $data['terms']['related']);
    }

    public function testAPageWithoutTermFieldsIsLeftAlone(): void
    {
        $event = $this->event(new stdClass());

        $this->listener()->onNormalize($event);

        self::assertSame(['title' => 'Egy'], $event->getData());
    }

    public function testSomethingThatIsNotThatEventIsLeftAlone(): void
    {
        $this->listener()->onNormalize(new stdClass());

        $this->expectNotToPerformAssertions();
    }

    private function listener(): PageTermsApiListener
    {
        $resolver = new TermResolver($this->terms, $this->fields, $this->registry, $this->assigner);

        return new PageTermsApiListener($this->fields, new TermSerializer($this->terms, $resolver, $this->taxonomies, new IdentityTranslator()));
    }

    /**
     * What the PageNormalizeEvent of the node bundle gives (the listener only reads that).
     *
     * @param array<string, mixed> $data
     */
    private function event(object $page, array $data = ['title' => 'Egy']): object
    {
        return new class($page, 'hu', $data) {
            /**
             * @param array<string, mixed> $data
             */
            public function __construct(private readonly object $page, private readonly string $locale, private array $data)
            {
            }

            public function getPage(): object
            {
                return $this->page;
            }

            public function getLocale(): string
            {
                return $this->locale;
            }

            /**
             * @return array<string, mixed>
             */
            public function getData(): array
            {
                return $this->data;
            }

            /**
             * @param array<string, mixed> $data
             */
            public function setData(array $data): void
            {
                $this->data = $data;
            }
        };
    }
}

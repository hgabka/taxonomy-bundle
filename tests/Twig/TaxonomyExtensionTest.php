<?php

namespace Hgabka\TaxonomyBundle\Tests\Twig;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Query\TermQueryHelper;
use Hgabka\TaxonomyBundle\Taxonomy\TermResolver;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Twig\TaxonomyExtension;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * @coversNothing
 */
class TaxonomyExtensionTest extends OrmTestCase
{
    public function testTheTermsOfAnEntityInTheLanguageOfTheRequest(): void
    {
        $post = $this->post($this->term('tags', ['hu' => 'Szépség', 'en' => 'Beauty']), $this->term('tags', ['hu' => 'Haj']));

        // the title is of a language: the template asks for it (in a project the entity knows the language of the request)
        self::assertSame('Szépség, Haj', $this->render("{{ terms_of(post, 'topics')|map(t => t.title('hu'))|join(', ') }}", ['post' => $post]));

        $english = new Request();
        $english->setLocale('en');
        $this->requests->push($english);
        self::assertSame('Beauty', $this->render("{{ terms_of(post, 'topics')|map(t => t.title('en'))|join(', ') }}", ['post' => $post]), 'the language of the request');
        self::assertSame('Haj', $this->render("{{ terms_of(post, 'topics', 'hu')|map(t => t.title('hu'))|last }}", ['post' => $post]), 'the language can be given');
    }

    public function testTheSlugOfATermIsThere(): void
    {
        $post = $this->post($this->term('tags', ['hu' => 'Szépség']));

        self::assertSame('szepseg', $this->render("{% for t in terms_of(post, 'topics') %}{{ t.slug('hu') }}{% endfor %}", ['post' => $post]));
    }

    public function testTheEffectiveTermsHaveTheTermsAbove(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $post = new Post();
        $post->setMainCategory($women);
        $this->em->persist($post);
        $this->em->flush();

        self::assertSame('Parfüm › Női', $this->render("{{ effective_terms_of(post, 'mainCategory')|map(t => t.title('hu'))|join(' › ') }}", ['post' => $post]));
    }

    public function testTheTreeAndTheBreadcrumb(): void
    {
        $perfume = $this->term('categories', ['hu' => 'Parfüm']);
        $women = $this->term('categories', ['hu' => 'Női'], $perfume);
        $this->em->refresh($women);

        self::assertSame('Parfüm:1 Női:2', $this->render("{% for t in term_tree('categories') %}{{ t.title('hu') }}:{{ t.level }}{{ not loop.last ? ' ' }}{% endfor %}"));
        self::assertSame('Parfüm / Női', $this->render("{{ term_breadcrumb(term)|map(t => t.title('hu'))|join(' / ') }}", ['term' => $women]));
    }

    public function testTheCountOfAnEntityOfATerm(): void
    {
        $beauty = $this->term('tags', ['hu' => 'Szépség']);
        $this->post($beauty);
        $this->post($beauty);

        self::assertSame('2', $this->render("{{ term_count(term, class, 'topics') }}", ['term' => $beauty, 'class' => Post::class]));
        self::assertSame('2', $this->render("{{ term_count(term, class, 'topics', 'exact') }}", ['term' => $beauty, 'class' => Post::class]));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context = []): string
    {
        $extension = new TaxonomyExtension(
            new TermResolver($this->terms, $this->fields, $this->registry, $this->assigner),
            $this->terms,
            new TermQueryHelper($this->fields, $this->terms, $this->registry),
            $this->requests,
        );
        $twig = new Environment(new ArrayLoader(['t' => $template]));
        $twig->addExtension($extension);

        return trim($twig->render('t', $context));
    }

    private function post(Term ...$topics): Post
    {
        $post = new Post();
        foreach ($topics as $topic) {
            $post->getTopics()->add($topic);
        }
        $this->em->persist($post);
        $this->em->flush();

        return $post;
    }
}

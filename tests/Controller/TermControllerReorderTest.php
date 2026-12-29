<?php

namespace Hgabka\TaxonomyBundle\Tests\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Controller\TermController;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRoots;
use Hgabka\TaxonomyBundle\Taxonomy\TermDepthRule;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * A move that the tree does not allow is turned down before anything is done. (A move that is allowed goes on to the
 * action of the utils bundle, that needs a whole admin: it is tried in a real one.)
 *
 * @coversNothing
 */
class TermControllerReorderTest extends OrmTestCase
{
    public function testAMoveThatGoesTooDeepIsTurnedDown(): void
    {
        $top = $this->term('sections', ['hu' => 'Blog']);
        $child = $this->term('sections', ['hu' => 'Hírek'], $top);
        $other = $this->term('sections', ['hu' => 'Archívum']);
        foreach ([$top, $child, $other] as $term) {
            $this->em->refresh($term);
        }

        $response = $this->controller()->reorderAction(new Request([], ['nodes' => [$other->getId()], 'parent' => [$other->getId() => $child->getId()]]));

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['Error' => 'hg_taxonomy.validation.too_deep'], json_decode((string) $response->getContent(), true));
    }

    public function testAMoveIntoItsOwnSubtreeIsTurnedDown(): void
    {
        $parfum = $this->term('categories', ['hu' => 'Parfüm']);
        $noi = $this->term('categories', ['hu' => 'Női'], $parfum);
        $this->em->refresh($parfum);
        $this->em->refresh($noi);

        $response = $this->controller()->reorderAction(new Request([], ['nodes' => [$parfum->getId()], 'parent' => [$parfum->getId() => $noi->getId()]]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['Error' => 'hg_taxonomy.validation.parent_descendant'], json_decode((string) $response->getContent(), true));
    }

    private function controller(): TermController
    {
        return new TermController(
            $this->createStub(ManagerRegistry::class),
            new TaxonomyRoots($this->terms, $this->taxonomies),
            $this->taxonomies,
            $this->terms,
            new TermDepthRule($this->taxonomies, $this->terms),
            new IdentityTranslator(),
            $this->usage,
            $this->merger,
        );
    }
}

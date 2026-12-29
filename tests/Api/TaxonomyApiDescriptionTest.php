<?php

namespace Hgabka\TaxonomyBundle\Tests\Api;

use Hgabka\NodeBundle\Api\OpenApi\OpenApiProviderInterface;
use Hgabka\TaxonomyBundle\Api\TaxonomyApiDescription;
use Hgabka\TaxonomyBundle\Controller\TermApiController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Routing\Attribute\Route;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * @coversNothing
 */
class TaxonomyApiDescriptionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!interface_exists(OpenApiProviderInterface::class)) {
            require __DIR__ . '/../Stubs/OpenApiProviderInterface.php';
        }
    }

    public function testEveryRouteOfTheControllerIsDescribed(): void
    {
        $routes = [];
        foreach (new ReflectionClass(TermApiController::class)->getMethods() as $method) {
            foreach ($method->getAttributes(Route::class) as $attribute) {
                $routes[] = $attribute->getArguments()['name'];
            }
        }
        $described = array_keys(new TaxonomyApiDescription()->getOperations());
        sort($routes);
        sort($described);

        $this->assertSame($routes, $described);
    }

    public function testEveryReferenceHasASchema(): void
    {
        $description = new TaxonomyApiDescription();
        $json = json_encode([$description->getOperations(), $description->getSchemas()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        preg_match_all('~#/components/schemas/(\w+)~', $json, $matches);

        $this->assertSame([], array_diff($matches[1], array_keys($description->getSchemas())));
    }
}

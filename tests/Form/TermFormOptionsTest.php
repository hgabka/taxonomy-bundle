<?php

namespace Hgabka\TaxonomyBundle\Tests\Form;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Form\TermFormOptions;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * @coversNothing
 */
class TermFormOptionsTest extends TestCase
{
    public function testTheTabsAreTheLanguagesOfTheProjectWithATitleAndASlug(): void
    {
        $utils = new HgabkaUtils(new Container(new ParameterBag(['requiredlocales' => 'hu|en'])));

        $options = new TermFormOptions($utils)->translations();

        self::assertSame(Term::class, $options['translatable_class']);
        self::assertSame(['hu', 'en'], $options['enabled_locales']);
        self::assertSame('*', $options['children_excluded']);
        self::assertSame(['title', 'slug'], array_keys($options['children']));
        self::assertSame(TextType::class, $options['children']['title']['child_type']);
        self::assertFalse($options['children']['title']['required'], 'a title in at least one language, TermTitled keeps that');
        self::assertFalse($options['required']);
        self::assertFalse($options['label']);
    }

    public function testOneLanguageIsOneTab(): void
    {
        $utils = new HgabkaUtils(new Container(new ParameterBag(['requiredlocales' => 'hu'])));

        self::assertSame(['hu'], new TermFormOptions($utils)->translations()['enabled_locales']);
    }
}

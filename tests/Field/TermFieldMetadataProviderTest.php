<?php

namespace Hgabka\TaxonomyBundle\Tests\Field;

use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Field\TermFieldDescriptor;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyDefinition;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Article;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Document;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Tests\Support\OrmTestCase;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;
use stdClass;

/**
 * @coversNothing
 */
class TermFieldMetadataProviderTest extends OrmTestCase
{
    public function testTheFieldsOfAnEntityComeFromTheAttributesAndTheMapping(): void
    {
        $fields = $this->fields->getFields(Post::class);

        self::assertSame(['mainCategory', 'topics', 'related'], array_keys($fields));

        $main = $fields['mainCategory'];
        self::assertSame('categories', $main->taxonomy);
        self::assertFalse($main->multiple, 'a ManyToOne holds one term');
        self::assertNull($main->max);
        self::assertNull($main->allowCreate);
        self::assertFalse($main->onlyLeaves);
        self::assertSame(Post::class . '::mainCategory', $main->getLabel());

        $topics = $fields['topics'];
        self::assertSame('tags', $topics->taxonomy);
        self::assertTrue($topics->multiple, 'a ManyToMany holds many');
        self::assertSame(3, $topics->max);
        self::assertTrue($topics->allowCreate);

        self::assertTrue($fields['related']->onlyLeaves);
    }

    public function testOneFieldByItsName(): void
    {
        self::assertSame('tags', $this->fields->getField(Post::class, 'topics')->taxonomy);

        $this->expectException(InvalidTermFieldException::class);
        $this->expectExceptionMessage('is not a term field');

        $this->fields->getField(Post::class, 'title');
    }

    public function testTheFieldsOfTheMappedSuperclassBelongToTheEntities(): void
    {
        $fields = $this->fields->getFields(Article::class);

        self::assertEqualsCanonicalizing(['labels', 'section'], array_keys($fields));
        self::assertSame(Article::class, $fields['labels']->class);
        self::assertTrue($fields['labels']->multiple);
        self::assertSame('sections', $fields['section']->taxonomy);
    }

    public function testClassesWithoutTermFieldsHaveNone(): void
    {
        self::assertSame([], $this->fields->getFields(Term::class));
        self::assertFalse($this->fields->hasFields(Term::class));
        self::assertTrue($this->fields->hasFields(Post::class));
        self::assertSame([], $this->fields->getFields(stdClass::class), 'a class that is not an entity');
    }

    public function testAllTheEntitiesWithTermFields(): void
    {
        $all = $this->fields->all();

        self::assertEqualsCanonicalizing([Post::class, Article::class, Document::class], array_keys($all), 'with the entity that has external fields');
        self::assertSame([], $this->fields->problems());
    }

    public function testAFieldMayAllowCreateByItselfOrByTheTaxonomy(): void
    {
        $fields = $this->fields->getFields(Post::class);
        $manual = new TaxonomyDefinition('categories', 'categories', null, false);
        $open = new TaxonomyDefinition('categories', 'categories', null, true);

        self::assertTrue($fields['topics']->isAllowCreate($manual), 'the field says yes');
        self::assertFalse($fields['mainCategory']->isAllowCreate($manual), 'the field says nothing: the taxonomy decides');
        self::assertTrue($fields['mainCategory']->isAllowCreate($open));
        self::assertFalse(new TermFieldDescriptor(Post::class, 'x', 'tags', false, null, false, false)->isAllowCreate($open), 'the field says no');
    }

    public function testADescriptorMakesTheConstraintAgain(): void
    {
        $constraint = $this->fields->getField(Post::class, 'topics')->toConstraint();

        self::assertInstanceOf(TermField::class, $constraint);
        self::assertSame('tags', $constraint->taxonomy);
        self::assertSame(3, $constraint->max);
        self::assertTrue($constraint->allowCreate);
        self::assertFalse($constraint->onlyLeaves);
    }
}

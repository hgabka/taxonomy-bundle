<?php

namespace Hgabka\TaxonomyBundle\Field;

use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionProperty;

use function is_a;

/**
 * The fields of the entities that hold terms (the properties with #[TermField]): read from the attribute by
 * reflection, and from the Doctrine mapping whether the field holds one term or many.
 */
final class TermFieldMetadataProvider
{
    /** @var array<class-string, array{fields: array<string, TermFieldDescriptor>, problems: list<string>}> */
    private array $classes = [];

    /** @var array<string, array{fields: array<string, TermFieldDescriptor>, problems: list<string>}> the external fields (hgabka_taxonomy.external_fields), by the entity (the name of a class that may not exist) */
    private array $external = [];

    /**
     * @param list<array<string, mixed>> $externalFields the external_fields of the configuration: fields of entities that
     *                                                   have no property for the terms (the terms are TermAssignment rows)
     */
    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly TaxonomyRegistry $taxonomies,
        array $externalFields = [],
    ) {
        $this->external = $this->readExternal($externalFields);
    }

    /**
     * The term fields of an entity (the property => the descriptor), empty for a class that has none.
     *
     * @param class-string $class
     *
     * @throws InvalidTermFieldException if a field of the class cannot work
     * @throws InvalidArgumentException
     *
     * @return array<string, TermFieldDescriptor>
     */
    public function getFields(string $class): array
    {
        $info = $this->describe($class);
        $external = $this->external[$class] ?? ['fields' => [], 'problems' => []];
        $problems = [...$info['problems'], ...$external['problems']];
        if ([] !== $problems) {
            throw new InvalidTermFieldException(implode("\n", $problems));
        }

        return [...$info['fields'], ...$external['fields']];
    }

    /**
     * Has the entity external term fields (the terms are TermAssignment rows)?
     *
     * @param class-string $class
     */
    public function isExternalTarget(string $class): bool
    {
        return isset($this->external[$class]);
    }

    /**
     * The external fields (by the entity).
     *
     * @return array<string, array<string, TermFieldDescriptor>>
     */
    public function externalFields(): array
    {
        return array_map(static fn (array $info): array => $info['fields'], $this->external);
    }

    /**
     * @param class-string $class
     *
     * @throws InvalidArgumentException
     */
    public function hasFields(string $class): bool
    {
        return [] !== $this->describe($class)['fields'] || [] !== ($this->external[$class]['fields'] ?? []);
    }

    /**
     * @param class-string $class
     *
     * @throws InvalidTermFieldException if the class has no such term field, or a field of it cannot work
     * @throws InvalidArgumentException
     */
    public function getField(string $class, string $field): TermFieldDescriptor
    {
        return $this->getFields($class)[$field]
            ?? throw new InvalidTermFieldException(sprintf('%s::%s is not a term field (there is no #[TermField] on it).', $class, $field));
    }

    /**
     * The term fields of all the entities of the project, by the class.
     *
     * @throws InvalidArgumentException
     *
     * @return array<class-string, array<string, TermFieldDescriptor>>
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->entityClasses() as $class) {
            $fields = $this->describe($class)['fields'];
            if ([] !== $fields) {
                $all[$class] = $fields;
            }
        }

        foreach ($this->external as $info) {
            foreach ($info['fields'] as $descriptor) {
                $all[$descriptor->class][$descriptor->field] = $descriptor;
            }
        }

        return $all;
    }

    /**
     * What is wrong with the term fields of the project (an unknown taxonomy, a field that is not an association to
     * Term, ...): one line for each, empty if all is well.
     *
     * @throws InvalidArgumentException
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        foreach ($this->entityMetadata() as $metadata) {
            array_push($problems, ...$this->read($metadata)['problems']);
        }

        foreach ($this->external as $info) {
            array_push($problems, ...$info['problems']);
        }

        return $problems;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, array{fields: array<string, TermFieldDescriptor>, problems: list<string>}>
     */
    private function readExternal(array $items): array
    {
        $external = [];
        foreach ($items as $item) {
            $class = (string) ($item['target'] ?? '');
            $field = (string) ($item['field'] ?? '');
            $taxonomy = (string) ($item['taxonomy'] ?? '');
            $label = $class . '::' . $field;

            if (!class_exists($class)) {
                $external[$class]['problems'][] = sprintf('%s: the entity of the external field does not exist.', $label);
                $external[$class]['fields'] ??= [];

                continue;
            }

            $external[$class]['fields'] ??= [];
            $external[$class]['problems'] ??= [];

            if (!$this->taxonomies->has($taxonomy)) {
                $external[$class]['problems'][] = sprintf('%s: the taxonomy "%s" of the external field is not configured (hgabka_taxonomy.taxonomies). Known taxonomies: %s.', $label, $taxonomy, implode(', ', $this->taxonomies->codes()) ?: 'none');

                continue;
            }

            if (isset($external[$class]['fields'][$field])) {
                $external[$class]['problems'][] = sprintf('%s: the external field is given twice.', $label);

                continue;
            }

            $multiple = (bool) ($item['multiple'] ?? true);
            $max = isset($item['max']) ? (int) $item['max'] : null;
            if (!$multiple && null !== $max) {
                $external[$class]['problems'][] = sprintf('%s: the max of the external field is for a field of many terms, this one holds one.', $label);

                continue;
            }

            $external[$class]['fields'][$field] = new TermFieldDescriptor(
                $class,
                $field,
                $taxonomy,
                $multiple,
                $max,
                isset($item['allow_create']) ? (bool) $item['allow_create'] : null,
                (bool) ($item['only_leaves'] ?? false),
                true,
            );
        }

        return $external;
    }

    /**
     * @return list<class-string>
     */
    private function entityClasses(): array
    {
        $classes = [];
        foreach ($this->doctrine->getManagers() as $manager) {
            foreach ($manager->getMetadataFactory()->getAllMetadata() as $metadata) {
                if ($this->isEntity($metadata)) {
                    $classes[] = $metadata->getName();
                }
            }
        }

        return $classes;
    }

    /**
     * The metadata of every entity, read through an entity manager of its own. problems() runs when the cache is
     * warmed up, and the metadata warmer of Doctrine stops the warm up if the shared factory has loaded anything
     * before it. A new factory alone is not enough: listeners of loadClassMetadata ask the manager they get.
     *
     * @return list<ClassMetadata<object>>
     */
    private function entityMetadata(): array
    {
        $all = [];
        foreach ($this->doctrine->getManagers() as $manager) {
            $events = $manager instanceof EntityManagerInterface ? $manager->getEventManager() : null;
            if ($events instanceof EventManager) {
                $manager = new EntityManager($manager->getConnection(), $manager->getConfiguration(), $events);
            }
            foreach ($manager->getMetadataFactory()->getAllMetadata() as $metadata) {
                if ($this->isEntity($metadata)) {
                    $all[] = $metadata;
                }
            }
        }

        return $all;
    }

    /**
     * @phpstan-assert-if-true ClassMetadata<object> $metadata
     */
    private function isEntity(object $metadata): bool
    {
        return $metadata instanceof ClassMetadata && !$metadata->isMappedSuperclass && !$metadata->isEmbeddedClass;
    }

    /**
     * @param class-string $class
     *
     * @throws InvalidArgumentException
     *
     * @return array{fields: array<string, TermFieldDescriptor>, problems: list<string>}
     */
    private function describe(string $class): array
    {
        $manager = $this->doctrine->getManagerForClass($class);
        if (!$manager instanceof EntityManagerInterface) {
            return ['fields' => [], 'problems' => []];
        }

        $metadata = $manager->getClassMetadata($class);
        // the class a proxy stands for
        $class = $metadata->getName();

        return $this->classes[$class] ??= $this->read($metadata);
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @throws InvalidArgumentException
     *
     * @return array{fields: array<string, TermFieldDescriptor>, problems: list<string>}
     */
    private function read(ClassMetadata $metadata): array
    {
        $class = $metadata->getName();
        $fields = [];
        $problems = [];

        foreach ($this->propertiesWithAttribute($class) as $property) {
            $name = $property->getName();
            $label = $class . '::' . $name;

            /** @var TermField $constraint */
            $constraint = $property->getAttributes(TermField::class)[0]->newInstance();

            if (!$metadata->hasAssociation($name)) {
                $problems[] = sprintf('%s: #[TermField] is on a property that is not an association (it must be a ManyToOne or a ManyToMany to %s).', $label, Term::class);

                continue;
            }

            $target = $metadata->getAssociationTargetClass($name);
            if (!is_a($target, Term::class, true)) {
                $problems[] = sprintf('%s: #[TermField] is on an association to %s, not to %s.', $label, $target, Term::class);

                continue;
            }

            if (!$this->taxonomies->has($constraint->taxonomy)) {
                $problems[] = sprintf('%s: the taxonomy "%s" of #[TermField] is not configured (hgabka_taxonomy.taxonomies). Known taxonomies: %s.', $label, $constraint->taxonomy, implode(', ', $this->taxonomies->codes()) ?: 'none');

                continue;
            }

            $multiple = $metadata->isCollectionValuedAssociation($name);
            if (!$multiple && null !== $constraint->max) {
                $problems[] = sprintf('%s: the max of #[TermField] is for a field of many terms, this one holds one.', $label);

                continue;
            }

            $fields[$name] = TermFieldDescriptor::fromConstraint($class, $name, $constraint, $multiple);
        }

        return ['fields' => $fields, 'problems' => $problems];
    }

    /**
     * The properties of the class and its parents that have a #[TermField].
     *
     * @param class-string $class
     *
     * @return list<ReflectionProperty>
     */
    private function propertiesWithAttribute(string $class): array
    {
        $found = [];
        for ($current = new ReflectionClass($class); false !== $current; $current = $current->getParentClass()) {
            foreach ($current->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() === $current->getName() && [] !== $property->getAttributes(TermField::class)) {
                    $found[$property->getName()] ??= $property;
                }
            }
        }

        return array_values($found);
    }
}

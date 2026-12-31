<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\ClassNames;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use Throwable;

/**
 * The relationship methods of the models a class can reach, by name.
 *
 * The models are those the class's file imports, its @mixin tag names, and its typed properties and parameters
 * (closures' included) declare. A relationship method is a public method of the model whose declared return type
 * extends Eloquent's Relation and that Model itself does not have, so morphTo() and its siblings never count.
 */
final class RelationMethods
{
    private const string MODEL = Model::class;

    private const string RELATION = Relation::class;

    /**
     * Relationship method names per model already read, keyed by lower-cased model name.
     *
     * @var array<string, list<string>>
     */
    private static array $byModel = [];

    /**
     * Each relationship method's lower-cased name, with the short names of the models that have it.
     *
     * @param  ReflectionClass<object>  $class
     * @param  list<ClassMember>  $members
     * @return array<string, list<string>>
     */
    public static function reachableFrom(ReflectionClass $class, array $members): array
    {
        $relations = [];

        foreach (self::models($class, $members) as $model) {
            foreach (self::of($model) as $name) {
                $relations[$name][] = class_basename($model);
            }
        }

        return $relations;
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @param  list<ClassMember>  $members
     * @return list<string>
     */
    private static function models(ReflectionClass $class, array $members): array
    {
        $imports = ClassMember::imports($class);
        $candidates = [...$imports, ...self::mixins($class, $imports)];

        foreach ($class->getProperties() as $property) {
            array_push($candidates, ...self::typeNames($property->getType()));
        }

        foreach ($members as $member) {
            foreach ((new NodeFinder)->findInstanceOf([$member->node], Param::class) as $param) {
                array_push($candidates, ...self::nodeTypeNames($param->type));
            }
        }

        return array_values(array_unique(array_filter($candidates, ClassNames::isModel(...))));
    }

    /**
     * The classes the class's @mixin tags name, resolved against its imports and namespace.
     *
     * @param  ReflectionClass<object>  $class
     * @param  list<string>  $imports
     * @return list<string>
     */
    private static function mixins(ReflectionClass $class, array $imports): array
    {
        $doc = (string) $class->getDocComment();

        if (preg_match_all('/@mixin\s+\\\\?([\w\\\\]+)/', $doc, $matches) === 0) {
            return [];
        }

        $names = [];

        foreach ($matches[1] as $mixin) {
            $first = strtolower(explode('\\', $mixin)[0]);
            $import = array_find($imports, fn (string $import): bool => strtolower(class_basename($import)) === $first);

            $names[] = match (true) {
                $import !== null => $import.substr($mixin, strlen($first)),
                class_exists($mixin) => $mixin,
                default => $class->getNamespaceName().'\\'.$mixin,
            };
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private static function typeNames(?ReflectionType $type): array
    {
        $members = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

        return array_values(array_map(
            fn (ReflectionNamedType $named): string => $named->getName(),
            array_filter($members, fn (mixed $member): bool => $member instanceof ReflectionNamedType && ! $member->isBuiltin()),
        ));
    }

    /**
     * @return list<string>
     */
    private static function nodeTypeNames(?Node $type): array
    {
        return array_values(array_map(
            fn (Name $name): string => $name->toString(),
            (new NodeFinder)->findInstanceOf($type instanceof Node ? [$type] : [], Name::class),
        ));
    }

    /**
     * The lower-cased names of the model's relationship methods.
     *
     * @return list<string>
     */
    private static function of(string $model): array
    {
        $key = strtolower($model);

        if (isset(self::$byModel[$key])) {
            return self::$byModel[$key];
        }

        $relations = [];

        try {
            $methods = class_exists($model) ? new ReflectionClass($model)->getMethods(ReflectionMethod::IS_PUBLIC) : [];
        } catch (Throwable) {
            $methods = [];
        }

        foreach ($methods as $method) {
            if ($method->isStatic() || method_exists(self::MODEL, $method->getName()) || ! self::returnsRelation($method)) {
                continue;
            }

            $relations[] = strtolower($method->getName());
        }

        return self::$byModel[$key] = $relations;
    }

    private static function returnsRelation(ReflectionMethod $method): bool
    {
        $type = $method->getReturnType();

        if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return false;
        }

        try {
            return is_a($type->getName(), self::RELATION, true);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether a parameter is typed, and none of its types is a model, so a call on it is not a relationship call.
     */
    public static function typedAsNoModel(Param $param): bool
    {
        return $param->type instanceof Node && ! array_any(self::nodeTypeNames($param->type), ClassNames::isModel(...));
    }
}

<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Models;

use Dashworthy\PestPluginArchRails\Core\Inspector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Architecture\Elements\ObjectDescription;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

final readonly class StoredKeyInspector implements Inspector
{
    /**
     * @var list<string>
     */
    public const array COPIED = ['name', 'email'];

    /**
     * @var list<string>
     */
    public const array RELATED_PREFIXES = ['*_by', 'actor', 'holder', 'previous_holder'];

    public const string NOT_A_MODEL = 'Expecting an Eloquent model, but this class is not one. Narrow the selection with ->extending('.Model::class.'::class).';

    private const string MIGRATED = 'Run the rule in a test that boots the application and migrates the test database, such as one that uses RefreshDatabase';

    /**
     * @var list<string>
     */
    private array $copied;

    /**
     * @var list<string>
     */
    private array $relatedPrefixes;

    /**
     * @param  array<array-key, mixed>  $copied
     * @param  array<array-key, mixed>  $relatedPrefixes
     */
    public function __construct(array $copied = self::COPIED, array $relatedPrefixes = self::RELATED_PREFIXES)
    {
        if ($copied === []) {
            throw new InvalidArgumentException('The copied attributes must not be empty; an empty list would pass every model.');
        }

        $this->copied = array_values(array_map(function (mixed $attribute): string {
            if (! is_string($attribute) || preg_match('/^[a-z][a-z0-9_]*$/', $attribute) !== 1) {
                throw new InvalidArgumentException(sprintf('Each copied attribute must be a snake_case column name, such as \'email\', but %s is not.', var_export($attribute, true)));
            }

            return $attribute;
        }, $copied));

        $this->relatedPrefixes = array_values(array_map(function (mixed $prefix): string {
            if (! is_string($prefix) || preg_match('/^[a-z0-9_*]*[a-z0-9_][a-z0-9_*]*$/', $prefix) !== 1) {
                throw new InvalidArgumentException(sprintf('Each related prefix must be a snake_case name that may hold a * wildcard, such as \'*_by\', but %s is not; a bare * would fail every column ending in a copied attribute.', var_export($prefix, true)));
            }

            return $prefix;
        }, $relatedPrefixes));
    }

    public function __invoke(ObjectDescription $object): ?string
    {
        $class = $object->reflectionClass;

        if (! $class->isSubclassOf(Model::class)) {
            return self::NOT_A_MODEL;
        }

        if ($class->isAbstract()) {
            return null;
        }

        try {
            $model = ModelReflector::instantiate($class);
            $table = $model->getTable();
        } catch (Throwable $throwable) {
            return sprintf('Expecting %s to store keys, not copies, but resolving its table threw %s: %s. Declare the table with $table or #[Table], or exclude this class with ->ignoring(...).', $class->getName(), $throwable::class, $throwable->getMessage());
        }

        if (Model::getConnectionResolver() === null) {
            return sprintf('Expecting %s to store keys, not copies, but no database connection is available to read the columns of %s. %s.', $class->getName(), $table, self::MIGRATED);
        }

        try {
            $connection = $model->getConnection();
            $columns = $connection->getSchemaBuilder()->getColumnListing($table);
        } catch (Throwable $throwable) {
            return sprintf('Expecting %s to store keys, not copies, but reading the columns of %s threw %s: %s. %s.', $class->getName(), $table, $throwable::class, $throwable->getMessage(), self::MIGRATED);
        }

        if ($columns === []) {
            return sprintf("Expecting %s to store keys, not copies, but %s has no columns on the '%s' connection. %s.", $class->getName(), $table, $connection->getName(), self::MIGRATED);
        }

        $copies = $this->copiesIn($columns, $this->belongsToNames($class));

        if ($copies === []) {
            return null;
        }

        $prefixes = array_values(array_unique($copies));

        return sprintf(
            'Expecting %s to store keys, not copies, but %s %s a related row. Store %s as %s and read the name through %s.',
            $class->getName(),
            $this->listed(array_map(fn (string $column): string => $table.'.'.$column, array_keys($copies))),
            count($copies) === 1 ? 'copies' : 'copy',
            $this->listed($prefixes),
            count($prefixes) === 1 ? 'a foreign key' : 'foreign keys',
            count($prefixes) === 1 ? 'its relation' : 'their relations',
        );
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $relations
     * @return array<string, string>
     */
    private function copiesIn(array $columns, array $relations): array
    {
        $copies = [];

        foreach ($columns as $column) {
            foreach ($this->copied as $attribute) {
                $prefix = substr($column, 0, -strlen('_'.$attribute));

                if ($prefix === '' || ! str_ends_with($column, '_'.$attribute)) {
                    continue;
                }

                if (in_array($prefix, $relations, true)
                    || in_array($prefix, $columns, true)
                    || in_array($prefix.'_id', $columns, true)
                    || Str::is($this->relatedPrefixes, $prefix)) {
                    $copies[$column] = $prefix;

                    break;
                }
            }
        }

        return $copies;
    }

    /**
     * @param  ReflectionClass<covariant object>  $class
     * @return list<string>
     */
    private function belongsToNames(ReflectionClass $class): array
    {
        $names = [];

        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();

            if ($method->isStatic()
                || $method->getNumberOfRequiredParameters() > 0
                || ! $type instanceof ReflectionNamedType
                || $type->isBuiltin()
                || ! is_a($type->getName(), BelongsTo::class, true)) {
                continue;
            }

            $names[] = Str::snake($method->getName());
        }

        return $names;
    }

    /**
     * @param  list<string>  $items
     */
    private function listed(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' and '.$last;
    }
}

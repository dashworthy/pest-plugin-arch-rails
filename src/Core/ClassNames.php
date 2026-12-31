<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PhpParser\Node;
use PhpParser\Node\Name;
use ReflectionClass;
use Throwable;

final class ClassNames
{
    private const string MODEL = Model::class;

    private const string QUERY_BUILDER = Builder::class;

    /**
     * @var list<string>
     */
    public const array NON_QUERYING_DB_METHODS = [
        'aftercommit',
        'begintransaction',
        'commit',
        'disablequerylog',
        'enablequerylog',
        'flushquerylog',
        'getdrivername',
        'getquerylog',
        'listen',
        'logging',
        'prohibitdestructivecommands',
        'rollback',
        'transaction',
        'transactionlevel',
        'whenqueryingforlongerthan',
    ];

    /**
     * @param  ReflectionClass<object>  $context
     */
    public static function resolve(Node $class, ReflectionClass $context): ?string
    {
        if (! $class instanceof Name) {
            return null;
        }

        return match ($class->toLowerString()) {
            'self', 'static' => $context->getName(),
            'parent' => ($parent = $context->getParentClass()) === false ? null : $parent->getName(),
            default => ltrim($class->toString(), '\\'),
        };
    }

    public static function isModel(string $class): bool
    {
        try {
            return class_exists($class) && is_a($class, self::MODEL, true);
        } catch (Throwable) {
            return false;
        }
    }

    public static function isQueryBuilder(string $class): bool
    {
        try {
            return (class_exists($class) || interface_exists($class)) && is_a($class, self::QUERY_BUILDER, true);
        } catch (Throwable) {
            return false;
        }
    }

    public static function isDatabaseFacade(string $class): bool
    {
        return in_array(strtolower(ltrim($class, '\\')), [strtolower(DB::class), 'db'], true);
    }
}

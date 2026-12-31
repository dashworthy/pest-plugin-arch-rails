<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PhpParser\Node;
use PhpParser\Node\Name;
use ReflectionClass;
use Throwable;

/**
 * Resolves the class a call names and answers what kind of class it is.
 */
final class ClassNames
{
    private const string MODEL = Model::class;

    /**
     * Methods on the DB facade that never run a query of their own: transactions, query listeners and logging, and
     * connection settings.
     *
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
     * The fully qualified class a name refers to, with self and static read as the inspected class and parent as its
     * parent, or null for a dynamic class expression or a parent the class does not have.
     *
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

    /**
     * Whether the class is an Eloquent model, Model itself included.
     */
    public static function isModel(string $class): bool
    {
        try {
            return class_exists($class) && is_a($class, self::MODEL, true);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether the name is the DB facade, imported or through Laravel's global alias.
     */
    public static function isDatabaseFacade(string $class): bool
    {
        return in_array(strtolower(ltrim($class, '\\')), [strtolower(DB::class), 'db'], true);
    }
}

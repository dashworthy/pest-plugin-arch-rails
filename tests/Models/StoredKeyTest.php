<?php

use Dashworthy\PestPluginArchRails\Models\StoredKeyInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\NotAModel;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\ThrowingInitializerModel;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Comment;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Issue;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Link;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Lock;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Membership;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Person;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Record;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Revision;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys\Unmigrated;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function () {
    $database = new Manager;
    $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $database->bootEloquent();

    $tables = [
        'issues' => ['title', 'reported_by_name', 'reported_by_email'],
        'links' => ['linked_by', 'linked_by_name'],
        'memberships' => ['user_id', 'user_email'],
        'comments' => ['edited_by_person', 'last_editor_email'],
        'locks' => ['holder_name', 'previous_holder_email'],
        'people' => ['name', 'email', 'first_name', 'display_name'],
        'revisions' => ['parent_id', 'parent_title'],
    ];

    foreach ($tables as $table => $columns) {
        $database->getConnection()->getSchemaBuilder()->create($table, function (Blueprint $blueprint) use ($columns) {
            $blueprint->id();

            foreach ($columns as $column) {
                $blueprint->string($column)->nullable();
            }
        });
    }
});

afterEach(function () {
    Model::unsetConnectionResolver();
});

it('passes a model whose table stores its own name and email', function () {
    expect((new StoredKeyInspector)(objectDescription(Person::class)))->toBeNull();
});

it('passes an abstract model without reading a table', function () {
    expect((new StoredKeyInspector)(objectDescription(Record::class)))->toBeNull();
});

it('reports a copy that sits in place of the key', function () {
    expect((new StoredKeyInspector)(objectDescription(Issue::class)))
        ->toBe('Expecting '.Issue::class.' to store keys, not copies, but issues.reported_by_name and issues.reported_by_email copy a related row. Store reported_by as a foreign key and read the name through its relation.');
});

it('reports a copy beside a key or a relation', function (string $model, string $column, string $prefix) {
    expect((new StoredKeyInspector)(objectDescription($model)))
        ->toContain("but {$column} copies a related row. Store {$prefix} as a foreign key");
})->with([
    'a key column named for the prefix' => [Link::class, 'links.linked_by_name', 'linked_by'],
    'a key column named for the prefix and _id' => [Membership::class, 'memberships.user_email', 'user'],
    'a BelongsTo relation named for the prefix' => [Comment::class, 'comments.last_editor_email', 'last_editor'],
]);

it('names every prefix that holds a copy', function () {
    expect((new StoredKeyInspector)(objectDescription(Lock::class)))
        ->toContain('but locks.holder_name and locks.previous_holder_email copy a related row. Store holder and previous_holder as foreign keys and read the name through their relations.');
});

it('takes its own copied attributes', function () {
    $inspector = new StoredKeyInspector(['title']);

    expect($inspector(objectDescription(Revision::class)))->toContain('but revisions.parent_title copies a related row.')
        ->and($inspector(objectDescription(Issue::class)))->toBeNull()
        ->and((new StoredKeyInspector)(objectDescription(Revision::class)))->toBeNull();
});

it('takes its own related prefixes, with a wildcard', function () {
    expect((new StoredKeyInspector(relatedPrefixes: []))(objectDescription(Issue::class)))->toBeNull()
        ->and((new StoredKeyInspector(relatedPrefixes: []))(objectDescription(Link::class)))->toContain('links.linked_by_name')
        ->and((new StoredKeyInspector(relatedPrefixes: ['reported_*']))(objectDescription(Issue::class)))->toContain('issues.reported_by_name');
});

it('reports a class that is not a model', function () {
    expect((new StoredKeyInspector)(objectDescription(NotAModel::class)))->toBe(StoredKeyInspector::NOT_A_MODEL);
});

it('reports a model whose table cannot be resolved', function () {
    expect((new StoredKeyInspector)(objectDescription(ThrowingInitializerModel::class)))
        ->toStartWith('Expecting '.ThrowingInitializerModel::class.' to store keys, not copies, but resolving its table threw RuntimeException: initializer initializeThrowsOnInit() threw RuntimeException: boom.');
});

it('reports a table the test database has not migrated', function () {
    expect((new StoredKeyInspector)(objectDescription(Unmigrated::class)))
        ->toBe('Expecting '.Unmigrated::class." to store keys, not copies, but unmigrateds has no columns on the 'default' connection. Run the rule in a test that boots the application and migrates the test database, such as one that uses RefreshDatabase.");
});

it('reports that it needs a database connection', function () {
    Model::unsetConnectionResolver();

    expect((new StoredKeyInspector)(objectDescription(Issue::class)))
        ->toBe('Expecting '.Issue::class.' to store keys, not copies, but no database connection is available to read the columns of issues. Run the rule in a test that boots the application and migrates the test database, such as one that uses RefreshDatabase.');
});

it('reports a connection that cannot be read', function () {
    $database = new Manager;
    $database->addConnection(['driver' => 'sqlite', 'database' => '/no/such/directory/database.sqlite']);
    $database->bootEloquent();

    expect((new StoredKeyInspector)(objectDescription(Issue::class)))
        ->toStartWith('Expecting '.Issue::class.' to store keys, not copies, but reading the columns of issues threw ')
        ->toEndWith('Run the rule in a test that boots the application and migrates the test database, such as one that uses RefreshDatabase.');
});

it('refuses a rule that would mean nothing', function (array $copied, array $relatedPrefixes, string $message) {
    expect(fn () => new StoredKeyInspector($copied, $relatedPrefixes))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no copied attributes' => [[], [], 'must not be empty'],
    'a copied attribute that is not a column name' => [['Email'], [], "but 'Email' is not"],
    'a copied attribute that is not a string' => [[1], [], 'but 1 is not'],
    'a bare wildcard' => [['name'], ['*'], "but '*' is not"],
    'a related prefix that is not snake_case' => [['name'], ['linkedBy'], "but 'linkedBy' is not"],
]);

it('registers as an arch expectation', function () {
    expect(Person::class)->toStoreKeysNotCopies()->ensureLazyExpectationIsVerified();
    expect(Issue::class)->toStoreKeysNotCopies(['name', 'email'], [])->ensureLazyExpectationIsVerified();

    expect(fn () => expect(Issue::class)->toStoreKeysNotCopies()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'but issues.reported_by_name and issues.reported_by_email copy a related row');
});

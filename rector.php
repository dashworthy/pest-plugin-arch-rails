<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;

/*
 | The set selection is pestphp/pest-plugin-template's, on this repository's PHP
 | floor rather than the template's 8.1.
 |
 | src/ only: tests/Fixtures holds classes whose exact shape is the thing under
 | test — an abstract method on a trait, an empty final class — and a refactor
 | that "improves" one silently changes what the suite asserts.
 |
 | Every Autoload.php under src is skipped. ClosureToArrowFunctionRector rewrites the
 | registration into a single arrow expression, and that closure's reflected
 | signature is load bearing: Pest\Expectation::__call matches its return type
 | string exactly to choose the direct-invocation branch. The file is twelve
 | lines of hand-maintained framework adapter; it is not where automated
 | refactoring earns its keep.
 |
 | StringClassNameToClassConstantRector is skipped in the Models inspectors: their
 | failure messages quote ->extending(Illuminate\...\Model::class) as code for the
 | reader to copy, and the rule would splice a class constant into that text.
 */
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
    ])
    ->withSkip([
        __DIR__.'/src/*/Autoload.php',
        StringClassNameToClassConstantRector::class => [
            __DIR__.'/src/Models/MassAssignmentInspector.php',
            __DIR__.'/src/Models/TableNameInspector.php',
        ],
    ])
    ->withPhpSets(php84: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
    );

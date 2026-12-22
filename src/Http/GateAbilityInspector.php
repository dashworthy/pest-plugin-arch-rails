<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

/**
 * Compares the permissions that exist with the abilities the code checks, in both directions: a permission nothing
 * checks is dead weight, and an ability no permission backs can never be granted.
 */
final readonly class GateAbilityInspector
{
    /**
     * @param  array<int, string>  $directories  Where to look for Gate::allows() calls.
     * @param  array<int, string>  $alsoChecked  Abilities checked in ways source cannot show, such as names built at
     *                                           runtime or checked by a package.
     * @param  bool  $withArguments  Whether a check that passes a model or other argument after the ability counts,
     *                               for an app whose permissions are abilities that take a model.
     */
    public function __construct(
        private array $directories,
        private array $alsoChecked = [],
        private bool $withArguments = false,
    ) {}

    /**
     * One message per mismatch; an empty list when the two sides agree.
     *
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    public function __invoke(array $permissions): array
    {
        foreach ($this->directories as $directory) {
            if (! is_dir($directory)) {
                return [sprintf("The directory '%s' does not exist, so no abilities could be read from it. Fix the path.", $directory)];
            }
        }

        $inSource = GateAbilities::inDirectories($this->directories, $this->withArguments);
        $checked = array_unique([...$inSource, ...$this->alsoChecked]);
        $failures = [];

        foreach (array_diff(array_unique($permissions), $checked) as $unused) {
            $failures[] = sprintf("Permission '%s' exists, but nothing checks it. Check it where it is needed, or remove the permission.", $unused);
        }

        foreach (array_diff($inSource, $permissions) as $unknown) {
            $failures[] = sprintf("The code checks the ability '%s', but no such permission exists, so it can never be granted. Add the permission, or fix the ability name.", $unknown);
        }

        sort($failures);

        return $failures;
    }
}

<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

use PHPUnit\Architecture\Elements\ObjectDescription;

/**
 * An inspector that can say where each violation is, and can list every one in the class rather than only the first.
 */
interface LocatingInspector extends Inspector
{
    /**
     * Every violation in the class, in source order; none when it satisfies the rule.
     *
     * @return list<Finding>
     */
    public function findings(ObjectDescription $object): array;
}

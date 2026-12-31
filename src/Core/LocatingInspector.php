<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

use PHPUnit\Architecture\Elements\ObjectDescription;

interface LocatingInspector extends Inspector
{
    /**
     * @return list<Finding>
     */
    public function findings(ObjectDescription $object): array;
}

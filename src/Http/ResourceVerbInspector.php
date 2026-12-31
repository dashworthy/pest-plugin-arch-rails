<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\Inspector;
use InvalidArgumentException;
use PHPUnit\Architecture\Elements\ObjectDescription;

final readonly class ResourceVerbInspector implements Inspector
{
    /**
     * @var list<string>
     */
    public const array RESOURCE_VERBS = ['index', 'show', 'create', 'store', 'edit', 'update', 'destroy'];

    /**
     * @var list<string>
     */
    private array $verbs;

    /**
     * @param  array<array-key, mixed>  $verbs
     */
    public function __construct(array $verbs = self::RESOURCE_VERBS)
    {
        if ($verbs === []) {
            throw new InvalidArgumentException('The resource verbs must not be empty; an empty list would fail every controller.');
        }

        $this->verbs = array_values(array_map(function (mixed $verb): string {
            if (! is_string($verb) || preg_match('/^[a-z]+$/i', $verb) !== 1) {
                throw new InvalidArgumentException(sprintf('Each resource verb must be a single word of letters, such as \'store\', but %s is not.', var_export($verb, true)));
            }

            return strtolower($verb);
        }, $verbs));
    }

    public function __invoke(ObjectDescription $object): ?string
    {
        foreach (ControllerActions::of($object->reflectionClass) as $method) {
            $failure = $method->getName() === '__invoke'
                ? $this->inspectInvokable($object->reflectionClass->getShortName())
                : $this->inspectAction($method->getName());

            if ($failure !== null) {
                return $failure;
            }
        }

        return null;
    }

    private function inspectInvokable(string $class): string
    {
        $resource = (string) preg_replace('/Controller$/', '', $class);

        foreach ($this->verbs as $verb) {
            if (preg_match('/^'.ucfirst($verb).'(\p{Lu}.*)$/u', $resource, $matches) === 1) {
                return sprintf(
                    'Expecting %s to be a resource controller, but it is invokable. Move __invoke() to %sController::%s().',
                    $class,
                    $matches[1],
                    $verb,
                );
            }
        }

        return sprintf(
            'Expecting %s to be a resource controller, but it is invokable. Rename __invoke() to %s, on the controller named for the resource it acts on, as OrderReviewController::store() submits an order for review.',
            $class,
            $this->listed(array_map(fn (string $verb): string => $verb.'()', $this->verbs)),
        );
    }

    private function inspectAction(string $action): ?string
    {
        if (in_array(strtolower($action), $this->verbs, true)) {
            return null;
        }

        return sprintf(
            'Expecting %s() to be a resource action, but it is none of %s. Move it to a controller of its own, named for the resource it acts on.',
            $action,
            $this->listed($this->verbs),
        );
    }

    /**
     * @param  list<string>  $verbs
     */
    private function listed(array $verbs): string
    {
        $last = array_pop($verbs);

        return $verbs === [] ? (string) $last : implode(', ', $verbs).' or '.$last;
    }
}

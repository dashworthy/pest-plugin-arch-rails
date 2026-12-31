<?php

declare(strict_types=1);

/*
 * Stand-ins for framework classes this package does not install, loaded only by the tests that need them.
 */

namespace Illuminate\Routing {
    if (! class_exists(Controller::class)) {
        abstract class Controller
        {
            public function callAction(string $method, array $parameters): mixed
            {
                return $this->{$method}(...array_values($parameters));
            }
        }
    }
}

namespace Illuminate\Foundation\Auth\Access {
    if (! trait_exists(AuthorizesRequests::class)) {
        trait AuthorizesRequests
        {
            public function authorize(mixed $ability, mixed $arguments = []): mixed
            {
                return null;
            }
        }
    }
}

namespace Illuminate\Foundation\Validation {
    if (! trait_exists(ValidatesRequests::class)) {
        trait ValidatesRequests
        {
            public function validate(object $request, array $rules): array
            {
                return [];
            }

            public function validateWithBag(string $errorBag, object $request, array $rules): array
            {
                return [];
            }
        }
    }
}

namespace Illuminate\Validation {
    if (! class_exists(ValidationException::class)) {
        class ValidationException extends \Exception
        {
            public static function withMessages(array $messages): static
            {
                return new static('The given data was invalid.');
            }
        }
    }
}

namespace Illuminate\Foundation\Http {
    if (! class_exists(FormRequest::class)) {
        abstract class FormRequest
        {
            public function validator(): \Closure
            {
                return function (): void {};
            }
        }
    }
}

namespace Illuminate\Http\Resources\Json {
    if (! class_exists(JsonResource::class)) {
        class JsonResource
        {
            public $resource;

            public function __construct($resource)
            {
                $this->resource = $resource;
            }
        }
    }

    if (! class_exists(ResourceCollection::class)) {
        class ResourceCollection extends JsonResource {}
    }

    if (! class_exists(AnonymousResourceCollection::class)) {
        class AnonymousResourceCollection extends ResourceCollection {}
    }
}

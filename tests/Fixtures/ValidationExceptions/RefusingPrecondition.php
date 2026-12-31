<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RefusingPrecondition
{
    public function withMessages(int $running): void
    {
        if ($running > 3) {
            throw ValidationException::withMessages(['runs' => 'Too many runs are running.']);
        }
    }

    public function throwsNew(): never
    {
        throw new ValidationException('Too many runs are running.');
    }

    public function createsNew(): ValidationException
    {
        return new ValidationException('Too many runs are running.');
    }

    public function throwIf(bool $tooMany): void
    {
        throw_if($tooMany, ValidationException::class, 'Too many runs are running.');
    }

    public function throwIfNamed(bool $tooMany): void
    {
        throw_if(condition: $tooMany, exception: ValidationException::class);
    }

    public function throwUnless(bool $room): void
    {
        throw_unless($room, 'Illuminate\Validation\ValidationException', 'Too many runs are running.');
    }

    public function subclass(): void
    {
        throw OrderRefusal::withMessages(['order' => 'The order is closed.']);
    }

    public function rethrow(): void
    {
        try {
            $this->withMessages(4);
        } catch (ValidationException $refusal) {
            throw $refusal;
        }
    }

    public function rethrowParameter(ValidationException $given): never
    {
        throw $given;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function facadeValidate(array $data): void
    {
        Validator::validate($data, ['name' => 'required']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function madeValidate(array $data): void
    {
        Validator::make($data, ['name' => 'required'])->validate();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function helperValidate(array $data): void
    {
        validator($data, ['name' => 'required'])->validateWithBag('runs');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assignedValidate(array $data): void
    {
        $validator = Validator::make($data, ['name' => 'required']);

        $validator->validate();
    }
}

<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RefusingWithDomainExceptionAction
{
    /**
     * @var list<class-string<Throwable>>
     */
    public array $unreported = [ValidationException::class];

    public function __construct(private object $form) {}

    public function handle(bool $closed): void
    {
        throw_if($closed, OrderClosed::class);

        if ($closed) {
            throw new OrderClosed('The order is closed.');
        }
    }

    public function caught(): bool
    {
        try {
            $this->handle(true);
        } catch (ValidationException) {
            return false;
        }

        return true;
    }

    public function isRefusal(Throwable $error): bool
    {
        return $error instanceof ValidationException;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function checksFails(array $data): bool
    {
        $validator = Validator::make($data, ['name' => 'required']);

        return $validator->fails();
    }

    public function validatesSomethingElse(): void
    {
        $this->form->validate();
    }
}

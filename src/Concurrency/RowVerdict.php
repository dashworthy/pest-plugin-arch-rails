<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Concurrency;

final readonly class RowVerdict
{
    private const string PASSES = 'passes';

    private const string SKIPPED = 'skipped';

    private const string FAILS = 'fails';

    private function __construct(
        private string $state,
        private string $origin = '',
        private ?int $line = null,
        private ?string $note = null,
        private ?string $readWith = null,
        private bool $rows = false,
        private bool $hopped = false,
        private ?string $passedAs = null,
        private ?int $passedOn = null,
    ) {}

    public static function passes(): self
    {
        return new self(self::PASSES);
    }

    public static function skipped(): self
    {
        return new self(self::SKIPPED);
    }

    public static function incoming(string $origin, ?int $line, bool $rows, ?string $note = null): self
    {
        return new self(self::FAILS, $origin, $line, $note, rows: $rows);
    }

    public static function read(string $method, int $line, string $copyOf = ''): self
    {
        return new self(self::FAILS, $copyOf, $line, readWith: $method);
    }

    /**
     * @param  list<self>  $verdicts
     */
    public static function worst(array $verdicts): self
    {
        return array_find($verdicts, fn (self $verdict): bool => $verdict->fails())
            ?? array_find($verdicts, fn (self $verdict): bool => $verdict->state === self::SKIPPED)
            ?? ($verdicts === [] ? self::skipped() : self::passes());
    }

    public function fails(): bool
    {
        return $this->state === self::FAILS;
    }

    public function hop(): self
    {
        return $this->fails() && $this->passedAs === null
            ? new self($this->state, $this->origin, $this->line, $this->note, $this->readWith, $this->rows, true)
            : $this;
    }

    public function passedAs(string $argument, int $line): self
    {
        return $this->fails()
            ? new self($this->state, $this->origin, $this->line, $this->note, $this->readWith, $this->rows, $this->hopped, $argument, $line)
            : $this;
    }

    public function describe(string $receiver): string
    {
        $reference = $this->passedAs ?? $receiver;
        $trail = $this->passedAs === null ? '' : sprintf(', passed %s on line %d', $this->passedAs, $this->passedOn);

        if ($this->readWith !== null && $this->origin !== '') {
            return sprintf(
                '%s, read with %s() on line %d without lockForUpdate(). Re-read the row under a lock instead, such as ->lockForUpdate()->findOrFail(%s->id)',
                $trail,
                $this->readWith,
                $this->line,
                $this->origin,
            );
        }

        if ($this->readWith !== null) {
            return sprintf(
                '%s, read with %s() on line %d without lockForUpdate(). Add ->lockForUpdate() to the query, before ->%s()',
                $trail,
                $this->readWith,
                $this->line,
                $this->readWith,
            );
        }

        if ($this->hopped && $this->origin !== $reference) {
            $trail .= ', taken from '.$this->origin.($this->note === null && $this->line !== null ? ' on line '.$this->line : '');
        }

        if ($this->note !== null) {
            $trail .= ', '.$this->note;
        }

        return $trail.', which it did not read with lockForUpdate(). '.($this->rows
            ? 'Read the rows under a lock first, such as ->lockForUpdate()->get()'
            : sprintf('Re-read the row under a lock first, such as ->lockForUpdate()->findOrFail(%s->id)', $this->origin));
    }
}

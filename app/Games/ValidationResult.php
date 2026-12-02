<?php

namespace App\Games;

final class ValidationResult
{
    /** @param  array<string,string>  $errors  campo => mensaje */
    public function __construct(public readonly array $errors = []) {}

    public static function ok(): self
    {
        return new self;
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }
}

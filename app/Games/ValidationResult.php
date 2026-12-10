<?php

namespace App\Games;

final class ValidationResult
{
    /**
     * @param  array<string,string>  $errors  campo => mensaje (impiden guardar)
     * @param  array<string,string>  $warnings  campo => aviso (se guarda igual; el admin los muestra)
     */
    public function __construct(
        public readonly array $errors = [],
        public readonly array $warnings = [],
    ) {}

    public static function ok(): self
    {
        return new self;
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }
}

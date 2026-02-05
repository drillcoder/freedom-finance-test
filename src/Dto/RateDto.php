<?php

declare(strict_types=1);

namespace App\Dto;

readonly class RateDto
{
    public function __construct(
        public string $code,
        public int $nominal,
        public float $value,
    ) {
    }
}

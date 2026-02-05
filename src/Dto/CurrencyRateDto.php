<?php

declare(strict_types=1);

namespace App\Dto;

readonly class CurrencyRateDto implements \JsonSerializable
{
    public function __construct(
        public string $date,
        public string $currency,
        public string $base,
        public float $rate,
        public float $diff,
        public string $previousDate,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'date' => $this->date,
            'currency' => $this->currency,
            'base' => $this->base,
            'rate' => $this->rate,
            'diff' => $this->diff,
            'previous_date' => $this->previousDate,
        ];
    }
}

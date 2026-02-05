<?php

declare(strict_types=1);

namespace App\Message;

readonly class FetchRatesMessage
{
    public function __construct(
        private string $date
    ) {
    }

    /**
     * @throws \Exception
     */
    public function getDate(): \DateTimeInterface
    {
        return new \DateTime($this->date);
    }

    public function getDateString(): string
    {
        return $this->date;
    }
}

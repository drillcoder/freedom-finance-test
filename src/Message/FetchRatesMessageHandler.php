<?php

declare(strict_types=1);

namespace App\Message;

use App\Service\CurrencyRateService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
readonly class FetchRatesMessageHandler
{
    public function __construct(
        private CurrencyRateService $currencyRateService,
        private LoggerInterface $logger
    ) {
    }

    public function __invoke(FetchRatesMessage $message): void
    {
        $date = $message->getDate();

        $this->logger->info('Processing FetchRatesMessage', [
            'date' => $message->getDateString(),
        ]);

        try {
            $count = $this->currencyRateService->fetchAndStoreRates($date);

            $this->logger->info('Successfully fetched and stored rates', [
                'date' => $message->getDateString(),
                'count' => $count,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to fetch rates', [
                'date' => $message->getDateString(),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}

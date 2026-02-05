<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CurrencyRateDto;
use App\Entity\CurrencyRate;
use App\Repository\CurrencyRateRepository;
use App\Service\Exception\CbrApiClientException;
use App\Service\Exception\CurrencyRateServiceException;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class CurrencyRateService
{
    private const CACHE_TTL = 86400; // 24 hours
    private const BASE_CURRENCY = 'RUR';

    public function __construct(
        private readonly CbrApiClient $cbrApiClient,
        private readonly CurrencyRateRepository $repository,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws CurrencyRateServiceException
     */
    public function getRate(
        \DateTimeInterface $date,
        string $currency,
        string $baseCurrency = self::BASE_CURRENCY
    ): CurrencyRateDto {
        $currency = strtoupper($currency);
        $baseCurrency = strtoupper($baseCurrency);

        if ($baseCurrency === self::BASE_CURRENCY) {
            return $this->getDirectRate($date, $currency);
        }

        return $this->getCrossRate($date, $currency, $baseCurrency);
    }

    /**
     * @throws InvalidArgumentException
     * @throws CurrencyRateServiceException
     */
    private function getDirectRate(\DateTimeInterface $date, string $currency): CurrencyRateDto
    {
        $cacheKey = "rate_{$date->format('Y-m-d')}_{$currency}";

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($date, $currency) {
            $item->expiresAfter(self::CACHE_TTL);

            try {
                $rate = $this->repository->findByDateAndCurrency($date, $currency);

                if (!$rate) {
                    $this->fetchAndStoreRates($date);
                    $rate = $this->repository->findByDateAndCurrency($date, $currency);
                }

                if (!$rate) {
                    throw new CurrencyRateServiceException(
                        "No rate found for currency {$currency} on date {$date->format('Y-m-d')}"
                    );
                }

                $normalizedRate = $rate->getNormalizedRate();

                $previousDate = (clone $date)->modify('-1 day');
                $previousRate = $this->repository->findByDateAndCurrency($previousDate, $currency);

                if (!$previousRate) {
                    $this->fetchAndStoreRates($previousDate);
                    $previousRate = $this->repository->findByDateAndCurrency($previousDate, $currency);
                }

                if (!$previousRate) {
                    throw new CurrencyRateServiceException(
                        "No previous rate found for currency {$currency} on date {$previousDate->format('Y-m-d')}"
                    );
                }

                $diff = round($normalizedRate - $previousRate->getNormalizedRate(), 6);

                return new CurrencyRateDto(
                    date: $rate->getDate()->format('Y-m-d'),
                    currency: $rate->getCurrencyCode(),
                    base: self::BASE_CURRENCY,
                    rate: round($normalizedRate, 6),
                    diff: $diff,
                    previousDate: $previousDate->format('Y-m-d')
                );
            } catch (CurrencyRateServiceException $e) {
                throw $e;
            } catch (\Exception $e) {
                $this->logger->error('Repository error in getDirectRate', [
                    'date' => $date->format('Y-m-d'),
                    'currency' => $currency,
                    'error' => $e->getMessage(),
                ]);
                throw new CurrencyRateServiceException(
                    "Failed to get rate for {$currency} on {$date->format('Y-m-d')}: {$e->getMessage()}",
                    0,
                    $e
                );
            }
        });
    }


    /**
     * @throws InvalidArgumentException
     * @throws CurrencyRateServiceException
     */
    private function getCrossRate(\DateTimeInterface $date, string $currency, string $baseCurrency): CurrencyRateDto
    {
        $cacheKey = "cross_rate_{$date->format('Y-m-d')}_{$currency}_{$baseCurrency}";

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($date, $currency, $baseCurrency) {
            $item->expiresAfter(self::CACHE_TTL);

            try {
                $currencyRate = $this->getDirectRate($date, $currency);
                $baseRate = $this->getDirectRate($date, $baseCurrency);

                $crossRate = $currencyRate->rate / $baseRate->rate;

                $diff = null;
                $previousDate = null;

                if ($currencyRate->diff !== null && $baseRate->diff !== null) {
                    $previousCurrencyRate = $currencyRate->rate - $currencyRate->diff;
                    $previousBaseRate = $baseRate->rate - $baseRate->diff;

                    if ($previousBaseRate > 0) {
                        $previousCrossRate = $previousCurrencyRate / $previousBaseRate;
                        $diff = round($crossRate - $previousCrossRate, 6);
                        $previousDate = $currencyRate->previousDate;
                    }
                }

                return new CurrencyRateDto(
                    date: $currencyRate->date,
                    currency: $currency,
                    base: $baseCurrency,
                    rate: round($crossRate, 6),
                    diff: $diff,
                    previousDate: $previousDate
                );
            } catch (CurrencyRateServiceException $e) {
                throw $e;
            } catch (\Exception $e) {
                $this->logger->error('Error in getCrossRate', [
                    'date' => $date->format('Y-m-d'),
                    'currency' => $currency,
                    'baseCurrency' => $baseCurrency,
                    'error' => $e->getMessage(),
                ]);
                throw new CurrencyRateServiceException(
                    "Failed to get cross rate for {$currency}/{$baseCurrency} on " .
                    "{$date->format('Y-m-d')}: {$e->getMessage()}",
                    0,
                    $e
                );
            }
        });
    }

    /**
     * @throws CurrencyRateServiceException
     */
    public function fetchAndStoreRates(\DateTimeInterface $date): int
    {
        try {
            if ($this->repository->hasRatesForDate($date)) {
                $this->logger->info('Rates already exist for date', ['date' => $date->format('Y-m-d')]);
                return 0;
            }

            $rates = $this->cbrApiClient->getRatesForDate($date);
            $entities = [];

            foreach ($rates as $rateDto) {
                $rate = new CurrencyRate();
                $rate->setDate($date)
                    ->setCurrencyCode($rateDto->code)
                    ->setNominal($rateDto->nominal)
                    ->setValue((string)$rateDto->value);

                $entities[] = $rate;
            }

            if (!empty($entities)) {
                $this->repository->saveMultiple($entities);
            }

            $this->logger->info('Stored rates for date', [
                'date' => $date->format('Y-m-d'),
                'count' => count($entities),
            ]);

            return count($entities);
        } catch (CbrApiClientException $e) {
            $this->logger->error('API error fetching rates', [
                'date' => $date->format('Y-m-d'),
                'error' => $e->getMessage(),
            ]);
            throw new CurrencyRateServiceException(
                "Failed to fetch and store rates for date {$date->format('Y-m-d')}: {$e->getMessage()}",
                0,
                $e
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to fetch and store rates', [
                'date' => $date->format('Y-m-d'),
                'error' => $e->getMessage(),
            ]);
            throw new CurrencyRateServiceException(
                "Failed to fetch and store rates for date {$date->format('Y-m-d')}: {$e->getMessage()}",
                0,
                $e
            );
        }
    }
}

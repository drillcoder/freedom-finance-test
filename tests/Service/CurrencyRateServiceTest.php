<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\RateDto;
use App\Entity\CurrencyRate;
use App\Repository\CurrencyRateRepository;
use App\Service\CbrApiClient;
use App\Service\CurrencyRateService;
use App\Service\Exception\CbrApiClientException;
use App\Service\Exception\CurrencyRateServiceException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class CurrencyRateServiceTest extends TestCase
{
    private CbrApiClient|MockObject $cbrApiClient;
    private CurrencyRateRepository|MockObject $repository;
    private CacheInterface|MockObject $cache;
    private CurrencyRateService $service;

    protected function setUp(): void
    {
        $this->cbrApiClient = $this->createMock(CbrApiClient::class);
        $this->repository = $this->createMock(CurrencyRateRepository::class);
        $this->cache = $this->createMock(CacheInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $this->service = new CurrencyRateService(
            $this->cbrApiClient,
            $this->repository,
            $this->cache,
            $logger,
        );
    }


    /**
     * @throws
     */
    public function testGetRateReturnsCorrectData(): void
    {
        $date = new \DateTime('2024-01-15');
        $previousDate = new \DateTime('2024-01-14');
        $currency = 'USD';

        $rate = new CurrencyRate();
        $rate->setDate($date)
            ->setCurrencyCode('USD')
            ->setNominal(1)
            ->setValue('88.123456');

        $previousRate = new CurrencyRate();
        $previousRate->setDate($previousDate)
            ->setCurrencyCode('USD')
            ->setNominal(1)
            ->setValue('87.888889');

        $this->cache->method('get')
            ->willReturnCallback(function ($key, $callback) {
                $item = $this->createMock(ItemInterface::class);
                return $callback($item);
            });

        $this->repository
            ->expects($this->exactly(2))
            ->method('findByDateAndCurrency')
            ->willReturnOnConsecutiveCalls($rate, $previousRate);

        $result = $this->service->getRate($date, $currency);

        $this->assertEquals('2024-01-15', $result->date);
        $this->assertEquals('USD', $result->currency);
        $this->assertEquals('RUR', $result->base);
        $this->assertEquals(88.123456, $result->rate);
        $this->assertEquals(0.234567, $result->diff);
        $this->assertEquals('2024-01-14', $result->previousDate);
    }

    /**
     * @throws
     */
    public function testGetRateThrowsServiceExceptionWhenRepositoryFails(): void
    {
        $date = new \DateTime('2024-01-15');
        $currency = 'USD';

        $this->cache->method('get')
            ->willReturnCallback(function ($key, $callback) {
                $item = $this->createMock(ItemInterface::class);
                return $callback($item);
            });

        $this->repository
            ->expects($this->once())
            ->method('findByDateAndCurrency')
            ->willThrowException(new \Exception('Database error'));

        $this->expectException(CurrencyRateServiceException::class);
        $this->expectExceptionMessage('Failed to get rate for USD on 2024-01-15');

        $this->service->getRate($date, $currency);
    }

    /**
     * @throws
     */
    public function testGetRateWithCrossRateCalculation(): void
    {
        $date = new \DateTime('2024-01-15');
        $previousDate = new \DateTime('2024-01-14');

        $usdRate = new CurrencyRate();
        $usdRate->setDate($date)
            ->setCurrencyCode('USD')
            ->setNominal(1)
            ->setValue('88.5');

        $usdPreviousRate = new CurrencyRate();
        $usdPreviousRate->setDate($previousDate)
            ->setCurrencyCode('USD')
            ->setNominal(1)
            ->setValue('88.0');

        $eurRate = new CurrencyRate();
        $eurRate->setDate($date)
            ->setCurrencyCode('EUR')
            ->setNominal(1)
            ->setValue('96.0');

        $eurPreviousRate = new CurrencyRate();
        $eurPreviousRate->setDate($previousDate)
            ->setCurrencyCode('EUR')
            ->setNominal(1)
            ->setValue('95.5');

        $this->cache->method('get')
            ->willReturnCallback(function ($key, $callback) {
                $item = $this->createMock(ItemInterface::class);
                return $callback($item);
            });

        $this->repository
            ->expects($this->exactly(4))
            ->method('findByDateAndCurrency')
            ->willReturnOnConsecutiveCalls(
                $usdRate,
                $usdPreviousRate,
                $eurRate,
                $eurPreviousRate,
            );

        $result = $this->service->getRate($date, 'USD', 'EUR');

        $this->assertEquals('2024-01-15', $result->date);
        $this->assertEquals('USD', $result->currency);
        $this->assertEquals('EUR', $result->base);
        $this->assertEquals(0.921875, $result->rate);
        $this->assertNotNull($result->diff);
        $this->assertEquals('2024-01-14', $result->previousDate);
    }

    /**
     * @throws
     */
    public function testGetRateThrowsExceptionWhenPreviousRateNotFound(): void
    {
        $date = new \DateTime('2024-01-15');

        $rate = new CurrencyRate();
        $rate->setDate($date)
            ->setCurrencyCode('USD')
            ->setNominal(1)
            ->setValue('88.123456');

        $this->cache->method('get')
            ->willReturnCallback(function ($key, $callback) {
                $item = $this->createMock(ItemInterface::class);
                return $callback($item);
            });

        $this->repository
            ->expects($this->exactly(3))
            ->method('findByDateAndCurrency')
            ->willReturnOnConsecutiveCalls($rate, null, null);

        $this->repository
            ->expects($this->once())
            ->method('hasRatesForDate');

        $this->cbrApiClient
            ->expects($this->once())
            ->method('getRatesForDate')
            ->willReturn([]);

        $this->expectException(CurrencyRateServiceException::class);
        $this->expectExceptionMessage('No previous rate found');

        $this->service->getRate($date, 'USD');
    }

    /**
     * @throws
     */
    public function testFetchAndStoreRatesSkipsExistingData(): void
    {
        $date = new \DateTime('2024-01-15');

        $this->repository
            ->expects($this->once())
            ->method('hasRatesForDate')
            ->with($date)
            ->willReturn(true);

        $this->cbrApiClient->expects($this->never())
            ->method('getRatesForDate');

        $count = $this->service->fetchAndStoreRates($date);

        $this->assertEquals(0, $count);
    }

    /**
     * @throws
     */
    public function testFetchAndStoreRatesFetchesNewData(): void
    {
        $date = new \DateTime('2024-01-15');

        $this->repository
            ->expects($this->once())
            ->method('hasRatesForDate')
            ->with($date)
            ->willReturn(false);

        $this->cbrApiClient
            ->expects($this->once())
            ->method('getRatesForDate')
            ->with($date)
            ->willReturn([
                new RateDto(
                    code: 'USD',
                    nominal: 1,
                    value: 88.123456,
                ),
                new RateDto(
                    code: 'EUR',
                    nominal: 1,
                    value: 96.654321,
                ),
            ]);

        $this->repository
            ->expects($this->once())
            ->method('saveMultiple')
            ->with($this->callback(function ($entities) {
                return is_array($entities) && count($entities) === 2;
            }));

        $count = $this->service->fetchAndStoreRates($date);

        $this->assertEquals(2, $count);
    }

    /**
     * @throws
     */
    public function testFetchAndStoreRatesThrowsServiceExceptionOnEntityManagerError(): void
    {
        $date = new \DateTime('2024-01-15');

        $this->repository
            ->expects($this->once())
            ->method('hasRatesForDate')
            ->with($date)
            ->willReturn(false);

        $this->cbrApiClient
            ->expects($this->once())
            ->method('getRatesForDate')
            ->with($date)
            ->willReturn([
                new RateDto(
                    code: 'USD',
                    nominal: 1,
                    value: 88.123456,
                ),
            ]);

        $this->repository
            ->expects($this->once())
            ->method('saveMultiple')
            ->willThrowException(new \Exception('Database constraint violation'));

        $this->expectException(CurrencyRateServiceException::class);
        $this->expectExceptionMessage('Failed to fetch and store rates for date 2024-01-15');

        $this->service->fetchAndStoreRates($date);
    }

    /**
     * @throws
     */
    public function testFetchAndStoreRatesThrowsServiceExceptionOnApiError(): void
    {
        $date = new \DateTime('2024-01-15');

        $this->repository
            ->expects($this->once())
            ->method('hasRatesForDate')
            ->with($date)
            ->willReturn(false);

        $this->cbrApiClient
            ->expects($this->once())
            ->method('getRatesForDate')
            ->with($date)
            ->willThrowException(
                new CbrApiClientException('API error: timeout')
            );

        $this->expectException(CurrencyRateServiceException::class);
        $this->expectExceptionMessage('Failed to fetch and store rates for date 2024-01-15');

        $this->service->fetchAndStoreRates($date);
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RateDto;
use App\Service\Exception\CbrApiClientException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CbrApiClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $baseUrl,
    ) {
    }

    /**
     * @return RateDto[]
     *
     * @throws CbrApiClientException
     */
    public function getRatesForDate(\DateTimeInterface $date): array
    {
        $formattedDate = $date->format('d/m/Y');
        $url = "{$this->baseUrl}?date_req={$formattedDate}";

        $this->logger->info('Fetching rates from CBR', [
            'date' => $formattedDate,
            'url' => $url,
        ]);

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 30,
                'headers' => [
                    'Accept' => 'application/xml',
                    'User-Agent' => 'CurrencyRatesApp/1.0',
                ],
            ]);

            $content = $response->getContent();

            return $this->parseXmlResponse($content);
        } catch (CbrApiClientException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Failed to fetch rates from CBR', [
                'date' => $formattedDate,
                'error' => $e->getMessage(),
            ]);

            throw new CbrApiClientException(
                "Failed to fetch rates from CBR for date {$formattedDate}: {$e->getMessage()}",
                0,
                $e
            );
        }
    }

    /**
     * @return RateDto[]
     *
     * @throws CbrApiClientException
     */
    private function parseXmlResponse(string $xmlContent): array
    {
        try {
            $xmlContent = mb_convert_encoding($xmlContent, 'UTF-8', 'Windows-1251');

            $xmlContent = preg_replace('/encoding="windows-1251"/i', 'encoding="UTF-8"', $xmlContent);

            $xml = @simplexml_load_string($xmlContent);

            if ($xml === false) {
                throw new CbrApiClientException('Failed to parse XML response from CBR');
            }

            $rates = [];

            foreach ($xml->Valute as $valute) {
                $code = (string)$valute->CharCode;
                $nominal = (int)$valute->Nominal;
                $value = (float)str_replace(',', '.', (string)$valute->Value);

                $rates[] = new RateDto(
                    code: $code,
                    nominal: $nominal,
                    value: $value,
                );
            }

            $this->logger->info('Parsed rates from CBR', [
                'count' => count($rates),
            ]);

            return $rates;
        } catch (CbrApiClientException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Error parsing XML response from CBR', [
                'error' => $e->getMessage(),
            ]);

            throw new CbrApiClientException(
                "Error parsing XML response from CBR: {$e->getMessage()}",
                0,
                $e
            );
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\RateDto;
use App\Service\CbrApiClient;
use App\Service\Exception\CbrApiClientException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CbrApiClientTest extends TestCase
{
    private HttpClientInterface|MockObject $httpClient;
    private CbrApiClient $client;
    private string $baseUrl = 'https://www.cbr-xml-daily.ru/daily.xml';

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $this->client = new CbrApiClient(
            $this->httpClient,
            $logger,
            $this->baseUrl,
        );
    }

    /**
     * @throws
     */
    public function testGetRatesForDateReturnsCorrectRates(): void
    {
        $date = new \DateTime('2024-01-15');
        $xmlResponse = $this->getValidXmlResponse();

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($xmlResponse);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                'GET',
                'https://www.cbr-xml-daily.ru/daily.xml?date_req=15/01/2024',
                [
                    'timeout' => 30,
                    'headers' => [
                        'Accept' => 'application/xml',
                        'User-Agent' => 'CurrencyRatesApp/1.0',
                    ],
                ],
            )
            ->willReturn($response);


        $rates = $this->client->getRatesForDate($date);

        $this->assertIsArray($rates);
        $this->assertCount(3, $rates);
        $this->assertInstanceOf(RateDto::class, $rates[0]);
        $this->assertEquals('USD', $rates[0]->code);
        $this->assertEquals(1, $rates[0]->nominal);
        $this->assertEquals(88.5, $rates[0]->value);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateThrowsExceptionOnHttpError(): void
    {
        $date = new \DateTime('2024-01-15');

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willThrowException(new \Exception('Connection timeout'));


        $this->expectException(CbrApiClientException::class);
        $this->expectExceptionMessage('Failed to fetch rates from CBR for date 15/01/2024');

        $this->client->getRatesForDate($date);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateThrowsExceptionOnInvalidXml(): void
    {
        $date = new \DateTime('2024-01-15');
        $invalidXml = 'This is not valid XML at all!';

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($invalidXml);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);

        $this->expectException(CbrApiClientException::class);
        $this->expectExceptionMessage('Failed to parse XML response from CBR');

        $this->client->getRatesForDate($date);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateHandlesWindows1251Encoding(): void
    {
        $date = new \DateTime('2024-01-15');
        $xmlResponseWindows = iconv('UTF-8', 'Windows-1251', $this->getValidXmlResponse());

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($xmlResponseWindows);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);


        $rates = $this->client->getRatesForDate($date);

        $this->assertIsArray($rates);
        $this->assertCount(3, $rates);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateParsesCurrencyCodeCorrectly(): void
    {
        $date = new \DateTime('2024-01-15');
        $xmlResponse = $this->getValidXmlResponse();

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($xmlResponse);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);


        $rates = $this->client->getRatesForDate($date);

        $this->assertEquals('USD', $rates[0]->code);
        $this->assertEquals('EUR', $rates[1]->code);
        $this->assertEquals('GBP', $rates[2]->code);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateParsesNominalCorrectly(): void
    {
        $date = new \DateTime('2024-01-15');
        $xmlResponse = $this->getValidXmlResponse();

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($xmlResponse);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);


        $rates = $this->client->getRatesForDate($date);

        $this->assertEquals(1, $rates[0]->nominal);
        $this->assertEquals(1, $rates[1]->nominal);
        $this->assertEquals(100, $rates[2]->nominal);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateParsesValueCorrectly(): void
    {
        $date = new \DateTime('2024-01-15');
        $xmlResponse = $this->getValidXmlResponse();

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($xmlResponse);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);


        $rates = $this->client->getRatesForDate($date);

        $this->assertIsFloat($rates[0]->value);
        $this->assertEquals(88.5, $rates[0]->value);
        $this->assertEquals(96.25, $rates[1]->value);
        $this->assertEquals(11050.0, $rates[2]->value);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateHandlesCommaDecimalSeparator(): void
    {
        $date = new \DateTime('2024-01-15');
        $xmlWithComma = <<<'XML'
<?xml version="1.0" encoding="Windows-1251"?>
<ValCurs Date="15.01.2024" name="Foreign Currency Market Rates">
    <Valute ID="R01235">
        <NumCode>840</NumCode>
        <CharCode>USD</CharCode>
        <Nominal>1</Nominal>
        <Name>US Dollar</Name>
        <Value>88,5</Value>
    </Valute>
    <Valute ID="R01239">
        <NumCode>978</NumCode>
        <CharCode>EUR</CharCode>
        <Nominal>1</Nominal>
        <Name>Euro</Name>
        <Value>96,25</Value>
    </Valute>
</ValCurs>
XML;

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($xmlWithComma);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);


        $rates = $this->client->getRatesForDate($date);

        $this->assertEquals(88.5, $rates[0]->value);
        $this->assertEquals(96.25, $rates[1]->value);
    }

    /**
     * @throws
     */
    public function testGetRatesForDateEmptyValuteList(): void
    {
        $date = new \DateTime('2024-01-15');
        $xmlResponseEmpty = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<ValCurs Date="15.01.2024" name="Foreign Currency Market Rates">
</ValCurs>
XML;

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($xmlResponseEmpty);

        $this->httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);


        $rates = $this->client->getRatesForDate($date);

        $this->assertIsArray($rates);
        $this->assertCount(0, $rates);
    }

    private function getValidXmlResponse(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="Windows-1251"?>
<ValCurs Date="15.01.2024" name="Foreign Currency Market Rates">
    <Valute ID="R01235">
        <NumCode>840</NumCode>
        <CharCode>USD</CharCode>
        <Nominal>1</Nominal>
        <Name>US Dollar</Name>
        <Value>88,5</Value>
    </Valute>
    <Valute ID="R01239">
        <NumCode>978</NumCode>
        <CharCode>EUR</CharCode>
        <Nominal>1</Nominal>
        <Name>Euro</Name>
        <Value>96,25</Value>
    </Valute>
    <Valute ID="R01035">
        <NumCode>826</NumCode>
        <CharCode>GBP</CharCode>
        <Nominal>100</Nominal>
        <Name>British Pound Sterling</Name>
        <Value>11050,00</Value>
    </Valute>
</ValCurs>
XML;
    }
}

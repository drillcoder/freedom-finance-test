<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CurrencyRateService;
use App\Service\Exception\CurrencyRateServiceException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class CurrencyRateController extends AbstractController
{
    public function __construct(
        private readonly CurrencyRateService $currencyRateService
    ) {
    }

    /**
     * Get currency exchange rate
     *
     * Query parameters:
     * - date: Date in Y-m-d format (required)
     * - currency: Currency code, e.g., USD, EUR (required)
     * - base: Base currency code (optional, default: RUR)
     */
    #[Route('/rate', name: 'api_rate', methods: ['GET'])]
    public function getRate(Request $request): JsonResponse
    {
        $dateStr = $request->query->get('date');
        $currency = $request->query->get('currency');
        $baseCurrency = $request->query->get('base', 'RUR');

        $errors = [];

        if (empty($dateStr)) {
            $errors[] = 'Parameter "date" is required (format: Y-m-d)';
        } else {
            $date = \DateTime::createFromFormat('Y-m-d', $dateStr);
            if (!$date) {
                $errors[] = 'Parameter "date" must be in Y-m-d format';
            }
        }

        if (empty($currency)) {
            $errors[] = 'Parameter "currency" is required (e.g., USD, EUR)';
        }

        if (!empty($errors)) {
            return $this->json([
                'error' => 'Validation failed',
                'details' => $errors,
            ], Response::HTTP_BAD_REQUEST);
        }

        try {
            $date = new \DateTime($dateStr);
            $result = $this->currencyRateService->getRate($date, $currency, $baseCurrency);

            return $this->json($result);
        } catch (CurrencyRateServiceException $e) {
            return $this->json([
                'error' => $e->getMessage(),
            ], Response::HTTP_NOT_FOUND);
        } catch (\Throwable $e) {
            return $this->json([
                'error' => 'Internal server error',
                'message' => $e->getMessage(),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Health check endpoint
     */
    #[Route('/health', name: 'api_health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return $this->json([
            'status' => 'ok',
            'timestamp' => (new \DateTime())->format('c'),
        ]);
    }
}

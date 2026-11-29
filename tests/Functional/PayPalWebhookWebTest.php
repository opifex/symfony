<?php

declare(strict_types=1);

namespace Tests\Functional;

use Override;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\HttpClientRequestsTrait;

final class PayPalWebhookWebTest extends WebTestCase
{
    use HttpClientRequestsTrait;

    #[Override]
    protected function setUp(): void
    {
        self::loadHttpClient();
    }

    public function testWebhookAcceptsValidPayPalEvent(): void
    {
        $paypalWebhookToken = $_ENV['PAYPAL_WEBHOOK_TOKEN'] ?? null;
        self::assertIsString($paypalWebhookToken);
        self::sendPostRequest(url: '/webhook/paypal?token=' . $paypalWebhookToken, params: [
            'id' => '8PT597110X687430LKGECATA',
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_ACCEPTED);
        self::assertQueuedMessageCount(count: 1, transport: 'webhook_events');
    }

    public function testWebhookReturnsUnauthorizedWithoutToken(): void
    {
        self::sendPostRequest(url: '/webhook/paypal', params: [
            'id' => '8PT597110X687430LKGECATA',
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_UNAUTHORIZED);
    }

    public function testWebhookReturnsNotAcceptableWhenEventTypeIsMissing(): void
    {
        $paypalWebhookToken = $_ENV['PAYPAL_WEBHOOK_TOKEN'] ?? null;
        self::assertIsString($paypalWebhookToken);
        self::sendPostRequest(url: '/webhook/paypal?token=' . $paypalWebhookToken, params: [
            'id' => '8PT597110X687430LKGECATA',
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_NOT_ACCEPTABLE);
    }
}

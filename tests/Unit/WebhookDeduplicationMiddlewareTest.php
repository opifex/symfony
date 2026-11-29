<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Infrastructure\Messenger\Middleware\WebhookDeduplicationMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Stamp\DeduplicateStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage;
use Symfony\Component\RemoteEvent\RemoteEvent;

final class WebhookDeduplicationMiddlewareTest extends TestCase
{
    #[DataProvider('providers')]
    public function testAddsAStampWithTheConfiguredTtl(string $provider, string $key): void
    {
        $bus = new MessageBus([new WebhookDeduplicationMiddleware(deduplicationTtl: 1200.0)]);
        $message = new ConsumeRemoteEventMessage($provider, new RemoteEvent('completed', 'event-id', []));

        $envelope = $bus->dispatch($message);

        self::assertSame($message, $envelope->getMessage());
        $stamp = $envelope->last(DeduplicateStamp::class);
        self::assertInstanceOf(DeduplicateStamp::class, $stamp);
        self::assertSame('webhook_deduplication:' . $key, (string) $stamp->getKey());
        self::assertSame(1200.0, $stamp->getTtl());
        self::assertFalse($stamp->onlyDeduplicateInQueue());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providers(): iterable
    {
        yield 'paypal' => ['paypal', 'paypal:event-id'];
        yield 'another provider' => ['another-provider', 'another-provider:event-id'];
    }

    #[DataProvider('unchangedEnvelopes')]
    public function testPreservesEnvelopesThatDoNotNeedAStamp(Envelope $envelope): void
    {
        $bus = new MessageBus([new WebhookDeduplicationMiddleware(deduplicationTtl: 900.0)]);

        $result = $bus->dispatch($envelope);

        self::assertSame($envelope->getMessage(), $result->getMessage());
        self::assertSame($envelope->all(), $result->all());
    }

    /**
     * @return iterable<string, array{Envelope}>
     */
    public static function unchangedEnvelopes(): iterable
    {
        $event = new RemoteEvent('completed', 'event-id', []);
        $message = new ConsumeRemoteEventMessage('paypal', $event);

        yield 'unrelated message' => [new Envelope(new stdClass())];
        yield 'missing event ID' => [new Envelope(new ConsumeRemoteEventMessage(
            'another-provider',
            new RemoteEvent('completed', '', []),
        ))];
        yield 'existing stamp' => [new Envelope($message, [new DeduplicateStamp('custom-key', 1800.0)])];
        yield 'legacy received message' => [new Envelope($message, [new ReceivedStamp('webhook_events')])];
        yield 'received stamped message' => [new Envelope($message, [
            new DeduplicateStamp('paypal:event-id'),
            new ReceivedStamp('webhook_events'),
        ])];
    }
}

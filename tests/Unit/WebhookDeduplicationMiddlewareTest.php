<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Infrastructure\Messenger\Middleware\WebhookDeduplicationMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Stamp\DeduplicateStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage;
use Symfony\Component\RemoteEvent\RemoteEvent;

final class WebhookDeduplicationMiddlewareTest extends TestCase
{
    /**
     * @throws ExceptionInterface
     */
    #[DataProvider('providers')]
    public function testAddsAStampWithTheConfiguredTtl(string $provider, string $key): void
    {
        $bus = new MessageBus([new WebhookDeduplicationMiddleware(deduplicationTtl: 1200.0)]);
        $message = new ConsumeRemoteEventMessage(
            type: $provider,
            event: new RemoteEvent(name: 'completed', id: 'event-id', payload: []),
        );

        $envelope = $bus->dispatch($message);

        self::assertSame($message, $envelope->getMessage());
        $stamp = $envelope->last(stampFqcn: DeduplicateStamp::class);
        self::assertInstanceOf(expected: DeduplicateStamp::class, actual: $stamp);
        self::assertSame(expected: 'webhook_deduplication:' . $key, actual: (string) $stamp->getKey());
        self::assertSame(expected: 1200.0, actual: $stamp->getTtl());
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

    /**
     * @throws ExceptionInterface
     */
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
        $event = new RemoteEvent(name: 'completed', id: 'event-id', payload: []);
        $message = new ConsumeRemoteEventMessage(type: 'paypal', event: $event);

        yield 'unrelated message' => [new Envelope(new stdClass())];
        yield 'missing event ID' => [
            new Envelope(
                new ConsumeRemoteEventMessage(
                    type: 'another-provider',
                    event: new RemoteEvent(name: 'completed', id: '', payload: []),
                ),
            ),
        ];
        yield 'existing stamp' => [new Envelope($message, [new DeduplicateStamp(key: 'custom-key', ttl: 1800.0)])];
        yield 'legacy received message' => [
            new Envelope($message, [
                new ReceivedStamp(transportName: 'webhook_events'),
            ]),
        ];
        yield 'received stamped message' => [
            new Envelope($message, [
                new DeduplicateStamp(key: 'paypal:event-id'),
                new ReceivedStamp(transportName: 'webhook_events'),
            ]),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Functional;

use App\Infrastructure\Adapter\PayPal\RemoteEvent\PayPalPaymentCaptureEvent;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\EventListener\ReleaseDeduplicationLockOnFailureListener;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DeduplicateStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage;
use Symfony\Component\RemoteEvent\RemoteEvent;

final class WebhookDeduplicationKernelTest extends KernelTestCase
{
    /**
     * @throws ExceptionInterface
     */
    public function testQueuesTheSameEventOnlyOnce(): void
    {
        $bus = self::getContainer()->get(id: 'default.bus');
        self::assertInstanceOf(expected: MessageBusInterface::class, actual: $bus);
        $bus->dispatch(self::createMessage(id: 'event-duplicate'));
        $bus->dispatch(self::createMessage(id: 'event-duplicate'));
        self::assertQueuedMessageCount(count: 1, transport: 'webhook_events');
    }

    /**
     * @throws ExceptionInterface
     */
    public function testQueuesDifferentEventsSeparately(): void
    {
        $bus = self::getContainer()->get(id: 'default.bus');
        self::assertInstanceOf(expected: MessageBusInterface::class, actual: $bus);
        $bus->dispatch(self::createMessage(id: 'event-first'));
        $bus->dispatch(self::createMessage(id: 'event-second'));
        self::assertQueuedMessageCount(count: 2, transport: 'webhook_events');
    }

    /**
     * @throws ExceptionInterface
     */
    public function testDeduplicatesAnotherProviderIndependently(): void
    {
        $bus = self::getContainer()->get(id: 'default.bus');
        self::assertInstanceOf(expected: MessageBusInterface::class, actual: $bus);
        $event = new RemoteEvent(name: 'completed', id: 'shared-event-id', payload: []);
        $bus->dispatch(new ConsumeRemoteEventMessage(type: 'paypal', event: $event));
        $bus->dispatch(new ConsumeRemoteEventMessage(type: 'another-provider', event: $event));
        $bus->dispatch(new ConsumeRemoteEventMessage(type: 'another-provider', event: $event));
        $bus->dispatch(new ConsumeRemoteEventMessage(type: 'paypal', event: $event));
        self::assertQueuedMessageCount(count: 2, transport: 'webhook_events');
    }

    /**
     * @throws ExceptionInterface
     */
    public function testSuccessfulHandlingReleasesTheLock(): void
    {
        $bus = self::getContainer()->get(id: 'default.bus');
        self::assertInstanceOf(expected: MessageBusInterface::class, actual: $bus);
        $bus->dispatch(self::createMessage(id: 'event-success'));
        self::consumeQueuedMessages(transport: 'webhook_events');
        self::assertQueuedMessageCount(count: 0, transport: 'webhook_events');
        $bus->dispatch(self::createMessage(id: 'event-success'));
        self::assertQueuedMessageCount(count: 1, transport: 'webhook_events');
    }

    /**
     * @throws ExceptionInterface
     */
    public function testQueuedStampSurvivesSerialization(): void
    {
        $bus = self::getContainer()->get(id: 'default.bus');
        self::assertInstanceOf(expected: MessageBusInterface::class, actual: $bus);
        $bus->dispatch(self::createMessage(id: 'event-serialized'));
        $transport = self::getContainer()->get(id: 'messenger.transport.webhook_events');
        self::assertInstanceOf(expected: InMemoryTransport::class, actual: $transport);
        $envelopes = iterator_to_array($transport->get());
        self::assertCount(expectedCount: 1, haystack: $envelopes);
        $stamp = reset(array: $envelopes)->last(stampFqcn: DeduplicateStamp::class);
        self::assertInstanceOf(expected: DeduplicateStamp::class, actual: $stamp);
        self::assertSame(expected: 'webhook_deduplication:paypal:event-serialized', actual: (string) $stamp->getKey());
        self::assertSame(expected: 900.0, actual: $stamp->getTtl());
        self::assertFalse($stamp->onlyDeduplicateInQueue());
    }

    /**
     * @throws ExceptionInterface
     */
    public function testRetryKeepsTheLockUntilTerminalFailure(): void
    {
        $bus = self::getContainer()->get(id: 'default.bus');
        self::assertInstanceOf(expected: MessageBusInterface::class, actual: $bus);
        $listener = self::getContainer()->get(id: 'messenger.failure.release_deduplication_lock_on_failure_listener');
        self::assertInstanceOf(expected: ReleaseDeduplicationLockOnFailureListener::class, actual: $listener);
        $envelope = $bus->dispatch(self::createMessage(id: 'event-failure'));
        $error = new RuntimeException(message: 'Payment processing failed.');
        $retry = new WorkerMessageFailedEvent($envelope, receiverName: 'webhook_events', error: $error);
        $retry->setForRetry();
        $listener->onMessageFailed($retry);
        $bus->dispatch(self::createMessage(id: 'event-failure'));
        self::assertQueuedMessageCount(count: 1, transport: 'webhook_events');
        $listener->onMessageFailed(
            event: new WorkerMessageFailedEvent($envelope, receiverName: 'webhook_events', error: $error),
        );
        $bus->dispatch(self::createMessage(id: 'event-failure'));
        self::assertQueuedMessageCount(count: 2, transport: 'webhook_events');
    }

    private static function createMessage(string $id): ConsumeRemoteEventMessage
    {
        return new ConsumeRemoteEventMessage(
            type: 'paypal',
            event: new PayPalPaymentCaptureEvent(
                name: PayPalPaymentCaptureEvent::COMPLETED,
                id: $id,
                payload: ['id' => $id, 'event_type' => 'PAYMENT.CAPTURE.COMPLETED'],
            ),
        );
    }
}

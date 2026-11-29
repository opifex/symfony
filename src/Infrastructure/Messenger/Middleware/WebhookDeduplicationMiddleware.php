<?php

declare(strict_types=1);

namespace App\Infrastructure\Messenger\Middleware;

use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\DeduplicateStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage;

#[AsMessageMiddleware(bus: 'default.bus', before: 'deduplicate_middleware')]
final readonly class WebhookDeduplicationMiddleware implements MiddlewareInterface
{
    public function __construct(
        #[Autowire('%env(float:WEBHOOK_DEDUPLICATION_TTL)%')]
        private float $deduplicationTtl,
    ) {
    }

    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $message = $envelope->getMessage();

        if (!$message instanceof ConsumeRemoteEventMessage) {
            return $stack->next()->handle($envelope, $stack);
        }

        if (
            $envelope->last(stampFqcn: DeduplicateStamp::class) !== null
            || $envelope->last(stampFqcn: ReceivedStamp::class) !== null
            || $message->getEvent()->getId() === ''
        ) {
            return $stack->next()->handle($envelope, $stack);
        }

        $deduplicationKey = 'webhook_deduplication:' . $message->getType() . ':' . $message->getEvent()->getId();
        $envelope = $envelope->with(new DeduplicateStamp(key: $deduplicationKey, ttl: $this->deduplicationTtl));

        return $stack->next()->handle($envelope, $stack);
    }
}

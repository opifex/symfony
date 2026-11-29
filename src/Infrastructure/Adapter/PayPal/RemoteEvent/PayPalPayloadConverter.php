<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\PayPal\RemoteEvent;

use Override;
use Symfony\Component\RemoteEvent\Exception\ParseException;
use Symfony\Component\RemoteEvent\PayloadConverterInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class PayPalPayloadConverter implements PayloadConverterInterface
{
    public function __construct(
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    #[Override]
    public function convert(array $payload): RemoteEvent
    {
        $violations = $this->validator->validate($payload, new Assert\Collection([
            'id' => [new Assert\NotBlank(), new Assert\Type(type: 'string')],
            'event_type' => [new Assert\NotBlank(), new Assert\Type(type: 'string')],
        ], allowExtraFields: true));

        if ($violations->count() > 0) {
            $violationsList = array_map(
                callback: fn(ConstraintViolationInterface $violation): string => implode(separator: ' ', array: [
                    $violation->getPropertyPath(),
                    $violation->getMessage(),
                ]),
                array: iterator_to_array($violations, preserve_keys: false),
            );
            throw new ParseException(
                message: sprintf('Invalid payload. %s', implode(separator: ' ', array: $violationsList)),
            );
        }

        /** @var string $id */
        $id = $payload['id'];
        /** @var string $eventType */
        $eventType = $payload['event_type'];

        $name = match ($eventType) {
            'PAYMENT.CAPTURE.DECLINED' => PayPalPaymentCaptureEvent::DECLINED,
            'PAYMENT.CAPTURE.COMPLETED' => PayPalPaymentCaptureEvent::COMPLETED,
            'PAYMENT.CAPTURE.PENDING' => PayPalPaymentCaptureEvent::PENDING,
            'PAYMENT.CAPTURE.REFUNDED' => PayPalPaymentCaptureEvent::REFUNDED,
            'PAYMENT.CAPTURE.REVERSED' => PayPalPaymentCaptureEvent::REVERSED,
            default => throw new ParseException(sprintf('Unsupported event type "%s".', $eventType)),
        };

        return new PayPalPaymentCaptureEvent($name, $id, $payload);
    }
}

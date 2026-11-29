<?php

declare(strict_types=1);

namespace App\Infrastructure\Serializer;

use Override;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Serializer\Exception\InvalidArgumentException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\String\UnicodeString;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Throwable;

final readonly class ExceptionNormalizer implements NormalizerInterface
{
    public function __construct(
        private KernelInterface $kernel,
    ) {
    }

    /**
     * @param array<array-key, mixed> $context
     * @return array<array-key, mixed>
     */
    #[Override]
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        if (!$data instanceof Throwable) {
            $data = new InvalidArgumentException(message: 'Object expected to be a valid exception type.');
        }

        $exception = [
            'code' => $this->generateExceptionCode($data),
            'error' => $data->getMessage(),
        ];

        if (method_exists($data, method: 'getViolations')) {
            /** @var ConstraintViolationListInterface $violations */
            $violations = $data->getViolations();
            $exception['violations'] = $this->formatViolations($violations);
        }

        if ($this->kernel->isDebug()) {
            $exception['trace'] = $this->formatExceptionTrace($data);
        }

        return $exception;
    }

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Throwable;
    }

    /**
     * @return array<string, bool>
     */
    #[Override]
    public function getSupportedTypes(?string $format): array
    {
        return [Throwable::class => true];
    }

    private function generateExceptionCode(Throwable $throwable): string
    {
        return Uuid::v5(Uuid::fromString(uuid: Uuid::NAMESPACE_OID), $throwable::class)->toString();
    }

    private function extractViolationObject(ConstraintViolationInterface $violation): ?string
    {
        $root = $violation->getRoot();

        return match (true) {
            is_object($root) => $root::class,
            is_string($root) => $root,
            default => null,
        };
    }

    private function formatViolationName(ConstraintViolationInterface $violation): string
    {
        return new UnicodeString($violation->getPropertyPath())->snake()->toString();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function formatExceptionTrace(Throwable $exception): array
    {
        $trace = static fn(Throwable $throwable): array => [
            'message' => $throwable->getMessage(),
            'file' => $throwable->getFile(),
            'type' => $throwable::class,
            'line' => $throwable->getLine(),
        ];
        $previous = $exception->getPrevious() !== null ? $trace($exception->getPrevious()) : [];

        return array_filter(
            array: [$trace($exception), $previous],
            callback: static fn(mixed $value): bool => $value !== [],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function formatViolations(ConstraintViolationListInterface $violations): array
    {
        return array_map(fn(ConstraintViolationInterface $violation): array => array_filter(
            array: [
                'name' => $this->formatViolationName($violation),
                'reason' => strtr((string) $violation->getMessage(), $violation->getParameters()),
                'object' => $this->kernel->isDebug() ? $this->extractViolationObject($violation) : null,
                'value' => $this->kernel->isDebug() ? $violation->getInvalidValue() : null,
            ],
            callback: static fn(mixed $value): bool => $value !== '' && $value !== null,
        ), iterator_to_array($violations, preserve_keys: false));
    }
}

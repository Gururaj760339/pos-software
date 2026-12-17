<?php

namespace Tests\Support;

use App\Services\Barcode\BarcodeGeneratorInterface;
use RuntimeException;

/**
 * A deterministic test double that returns a fixed queue of barcode values,
 * then repeats the last one forever once the queue is exhausted — used to
 * simulate genuine unique-constraint collisions and retries without relying
 * on real randomness.
 */
class QueuedBarcodeGenerator implements BarcodeGeneratorInterface
{
    private array $queue;

    public function __construct(array $values)
    {
        if ($values === []) {
            throw new RuntimeException('QueuedBarcodeGenerator requires at least one value.');
        }

        $this->queue = $values;
    }

    public function generateValue(): string
    {
        return count($this->queue) > 1 ? array_shift($this->queue) : $this->queue[0];
    }

    public function renderPngBase64(string $value): string
    {
        return base64_encode('fake-barcode:'.$value);
    }
}

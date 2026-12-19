<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(
        public readonly int $variantId,
        public readonly string $label,
        public readonly int $available,
        public readonly int $requested,
    ) {
        parent::__construct(
            $available > 0
                ? "الكمية المتاحة من \"{$label}\" هي {$available} فقط."
                : "نفد مخزون \"{$label}\"."
        );
    }
}

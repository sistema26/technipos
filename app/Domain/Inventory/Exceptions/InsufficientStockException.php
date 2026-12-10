<?php

namespace App\Domain\Inventory\Exceptions;

use DomainException;
use Throwable;

class InsufficientStockException extends DomainException
{
    public function __construct(
        public readonly string $productName,
        public readonly string $available,
        public readonly string $requested,
        public readonly ?int $productId = null,
        ?string $message = null,
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct(
            $message ?? "Stock insuficiente para {$productName}. Disponible: {$available}, solicitado: {$requested}.",
            $code,
            $previous
        );
    }

    /**
     * @return array{product_id: int|null, product_name: string, available: string, requested: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'product_name' => $this->productName,
            'available' => $this->available,
            'requested' => $this->requested,
            'message' => $this->getMessage(),
        ];
    }
}

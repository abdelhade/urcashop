<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PriceChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $tenantId,
        public int $productId,
        public int $variantId,
        public string $oldPrice,
        public string $newPrice,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel("tenant.{$this->tenantId}.product.{$this->productId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'price.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'variant_id' => $this->variantId,
            'old_price' => $this->oldPrice,
            'new_price' => $this->newPrice,
        ];
    }
}

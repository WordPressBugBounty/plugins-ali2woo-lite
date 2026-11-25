<?php

/**
 * Tracking state of a single WooCommerce order.
 *
 * The summary mirrors the counters used by AliNext (Lite version) when it switches order
 * statuses, so add-ons can make the same decisions without touching internals.
 *
 * @author Ali2Woo Team
 */

namespace AliNext_Lite;;

class TrackingSummaryDTO
{
    /**
     * @param TrackingEntryDTO[] $entries
     */
    public function __construct(
        public int $orderId,
        public array $entries = [],
        public int $externalOrdersCount = 0,
        public int $itemsWithTracking = 0,
        public int $itemsShipped = 0,
        public int $itemsDelivered = 0
    ) {
    }

    public function allItemsHaveTracking(): bool
    {
        return $this->externalOrdersCount > 0
            && $this->itemsWithTracking === $this->externalOrdersCount;
    }

    public function allShipped(): bool
    {
        return $this->allItemsHaveTracking()
            && $this->itemsShipped === $this->externalOrdersCount;
    }

    public function allDelivered(): bool
    {
        return $this->allItemsHaveTracking()
            && $this->itemsDelivered === $this->externalOrdersCount;
    }

    /**
     * @return string[]
     */
    public function getTrackingNumbers(): array
    {
        $numbers = [];

        foreach ($this->entries as $entry) {
            if ($entry->trackingNumber !== '' && !in_array($entry->trackingNumber, $numbers, true)) {
                $numbers[] = $entry->trackingNumber;
            }
        }

        return $numbers;
    }

    public function isEmpty(): bool
    {
        return empty($this->entries);
    }

    public function toArray(): array
    {
        return [
            'order_id' => $this->orderId,
            'entries' => array_map(static fn (TrackingEntryDTO $entry): array => $entry->toArray(), $this->entries),
            'tracking_numbers' => $this->getTrackingNumbers(),
            'external_orders_count' => $this->externalOrdersCount,
            'items_with_tracking' => $this->itemsWithTracking,
            'items_shipped' => $this->itemsShipped,
            'items_delivered' => $this->itemsDelivered,
            'all_items_have_tracking' => $this->allItemsHaveTracking(),
            'all_shipped' => $this->allShipped(),
            'all_delivered' => $this->allDelivered(),
        ];
    }
}

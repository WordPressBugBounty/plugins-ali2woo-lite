<?php

/**
 * Single tracking number of a single WooCommerce order item.
 *
 * @author Ali2Woo Team
 */

namespace AliNext_Lite;;

class TrackingEntryDTO
{
    public function __construct(
        public int $orderId,
        public int $orderItemId,
        public string $externalOrderId,
        public string $trackingNumber,
        public string $carrierName = '',
        public string $carrierUrl = '',
        public string $trackingStatus = ''
    ) {
    }

    public function isShipped(): bool
    {
        return WooCommerceOrderItem::check_is_shipped($this->trackingStatus);
    }

    public function isDelivered(): bool
    {
        return WooCommerceOrderItem::check_is_delivered($this->trackingStatus);
    }

    public function toArray(): array
    {
        return [
            'order_id' => $this->orderId,
            'order_item_id' => $this->orderItemId,
            'external_order_id' => $this->externalOrderId,
            'tracking_number' => $this->trackingNumber,
            'carrier_name' => $this->carrierName,
            'carrier_url' => $this->carrierUrl,
            'tracking_status' => $this->trackingStatus,
            'is_shipped' => $this->isShipped(),
            'is_delivered' => $this->isDelivered(),
        ];
    }
}

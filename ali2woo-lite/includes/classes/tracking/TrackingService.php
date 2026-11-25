<?php

/**
 * Public read/write API for order tracking data.
 *
 * AliNext (Lite version) remains the single writer of the tracking meta. Tracking add-ons
 * must read data through this service and must not access the meta directly.
 *
 * @author Ali2Woo Team
 */

namespace AliNext_Lite;;

use InvalidArgumentException;
use RuntimeException;
use WC_Order;

class TrackingService
{
    public function __construct(
        private ?Woocommerce $WoocommerceModel = null,
        private ?WoocommerceService $WoocommerceService = null
    ) {}

    /**
     * Normalize a list of tracking numbers (strings only, unique, no blanks).
     *
     * @param array $codes
     * @return string[]
     */
    public static function normalizeTrackingCodes(array $codes): array
    {
        $result = [];

        foreach ($codes as $code) {
            if (is_array($code) || is_object($code)) {
                continue;
            }

            $code = trim((string) $code);

            if ($code !== '' && !in_array($code, $result, true)) {
                $result[] = $code;
            }
        }

        return $result;
    }

    /**
     * Tracking numbers from $incoming that are not present in $existing.
     *
     * @param array $existing
     * @param array $incoming
     * @return string[]
     */
    public static function getNewTrackingCodes(array $existing, array $incoming): array
    {
        $existing = self::normalizeTrackingCodes($existing);
        $incoming = self::normalizeTrackingCodes($incoming);

        return array_values(array_diff($incoming, $existing));
    }

    /**
     * Add tracking numbers to an order item. AliNext (Lite version) remains the only writer
     * of the tracking meta; the order status is re-evaluated automatically.
     *
     * @param array $codes Tracking numbers to add.
     * @param array $data  Optional carrier_name, carrier_url, tracking_status.
     *
     * @throws InvalidArgumentException When the order or the order item is not found.
     */
    public function addTrackingCodes(
        int $orderId,
        int $orderItemId,
        array $codes,
        array $data = []
    ): TrackingSummaryDTO {
        [$order, $item] = $this->getOrderAndItem($orderId, $orderItemId);
        $a2wOrderItem = new WooCommerceOrderItem($item);

        $newCodes = array_values(array_unique(array_merge(
            self::normalizeTrackingCodes($a2wOrderItem->get_tracking_codes()),
            self::normalizeTrackingCodes($codes)
        )));

        return $this->updateItemTracking(
            $order,
            $item,
            $newCodes,
            $this->pickDataValue($data, 'carrier_name', (string) $a2wOrderItem->get_carrier_name()),
            $this->pickDataValue($data, 'carrier_url', (string) $a2wOrderItem->get_carrier_url()),
            $this->pickDataValue($data, 'tracking_status', (string) $a2wOrderItem->get_tracking_status())
        );
    }

    /**
     * Remove tracking numbers from an order item.
     *
     * @param array $codes Tracking numbers to remove.
     *
     * @throws InvalidArgumentException When the order or the order item is not found.
     */
    public function removeTrackingCodes(int $orderId, int $orderItemId, array $codes): TrackingSummaryDTO
    {
        [$order, $item] = $this->getOrderAndItem($orderId, $orderItemId);
        $a2wOrderItem = new WooCommerceOrderItem($item);

        $newCodes = array_values(array_diff(
            self::normalizeTrackingCodes($a2wOrderItem->get_tracking_codes()),
            self::normalizeTrackingCodes($codes)
        ));

        return $this->updateItemTracking(
            $order,
            $item,
            $newCodes,
            (string) $a2wOrderItem->get_carrier_name(),
            (string) $a2wOrderItem->get_carrier_url(),
            (string) $a2wOrderItem->get_tracking_status()
        );
    }

    /**
     * Set the tracking status of an order item (for example after an external
     * tracking provider synchronized the shipment).
     *
     * @param array $data Optional carrier_name, carrier_url.
     *
     * @throws InvalidArgumentException When the order or the order item is not found.
     */
    public function setTrackingStatus(
        int $orderId,
        int $orderItemId,
        string $status,
        array $data = []
    ): TrackingSummaryDTO {
        [$order, $item] = $this->getOrderAndItem($orderId, $orderItemId);
        $a2wOrderItem = new WooCommerceOrderItem($item);

        return $this->updateItemTracking(
            $order,
            $item,
            $a2wOrderItem->get_tracking_codes(),
            $this->pickDataValue($data, 'carrier_name', (string) $a2wOrderItem->get_carrier_name()),
            $this->pickDataValue($data, 'carrier_url', (string) $a2wOrderItem->get_carrier_url()),
            $status
        );
    }

    /**
     * Set the carrier of an order item.
     *
     * @throws InvalidArgumentException When the order or the order item is not found.
     */
    public function setTrackingCarrier(
        int $orderId,
        int $orderItemId,
        string $carrierName,
        string $carrierUrl = ''
    ): TrackingSummaryDTO {
        [$order, $item] = $this->getOrderAndItem($orderId, $orderItemId);
        $a2wOrderItem = new WooCommerceOrderItem($item);

        return $this->updateItemTracking(
            $order,
            $item,
            $a2wOrderItem->get_tracking_codes(),
            $carrierName,
            $carrierUrl,
            (string) $a2wOrderItem->get_tracking_status()
        );
    }

    /**
     * @return array{0: WC_Order, 1: mixed}
     *
     * @throws InvalidArgumentException
     */
    private function getOrderAndItem(int $orderId, int $orderItemId): array
    {
        $order = wc_get_order($orderId);

        if (!$order instanceof WC_Order) {
            throw new InvalidArgumentException(sprintf('Order %d was not found.', $orderId));
        }

        $item = $order->get_item($orderItemId);

        if (!$item) {
            throw new InvalidArgumentException(
                sprintf('Order item %d was not found in order %d.', $orderItemId, $orderId)
            );
        }

        return [$order, $item];
    }

    private function pickDataValue(array $data, string $key, string $default): string
    {
        return array_key_exists($key, $data) ? (string) $data[$key] : $default;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function updateItemTracking(
        WC_Order $order,
        $item,
        array $trackingCodes,
        string $carrierName,
        string $carrierUrl,
        string $trackingStatus
    ): TrackingSummaryDTO {
        $orderId = (int) $order->get_id();
        $a2wOrderItem = new WooCommerceOrderItem($item);

        $before = $this->buildSummary($order);
        $fromStatus = $order->get_status();

        $existingCodes = self::normalizeTrackingCodes($a2wOrderItem->get_tracking_codes());
        $newCodes = self::normalizeTrackingCodes($trackingCodes);
        $addedCodes = array_values(array_diff($newCodes, $existingCodes));
        $removedCodes = array_values(array_diff($existingCodes, $newCodes));

        $itemChanged = !empty($addedCodes)
            || !empty($removedCodes)
            || $a2wOrderItem->get_carrier_name() !== $carrierName
            || $a2wOrderItem->get_carrier_url() !== $carrierUrl
            || $a2wOrderItem->get_tracking_status() !== $trackingStatus;

        $a2wOrderItem->update_tracking_data($newCodes, $carrierName, $carrierUrl, $trackingStatus);
        $a2wOrderItem->save();

        $savedOrder = wc_get_order($orderId);
        $summaryAfterSave = $savedOrder instanceof WC_Order ? $this->buildSummary($savedOrder) : $before;

        if ($this->WoocommerceModel !== null) {
            $this->WoocommerceModel->apply_tracking_order_status($orderId, $summaryAfterSave);
        }

        $freshOrder = wc_get_order($orderId);
        $after = $freshOrder instanceof WC_Order ? $this->buildSummary($freshOrder) : $summaryAfterSave;
        $toStatus = $freshOrder instanceof WC_Order ? $freshOrder->get_status() : $fromStatus;

        $changes = [];

        if ($itemChanged) {
            $changes[] = [
                'order_item_id' => (int) $item->get_id(),
                'external_order_id' => (string) $a2wOrderItem->get_external_order_id(),
                'codes_added' => $addedCodes,
                'codes_removed' => $removedCodes,
                'carrier_name' => $carrierName,
                'carrier_url' => $carrierUrl,
                'tracking_status' => $trackingStatus,
            ];
        }

        $this->dispatchTrackingEvents($orderId, $addedCodes, $before, $after, $changes, $fromStatus, $toStatus);

        if (!empty($addedCodes)) {
            $this->recordTrackingPresence($orderId);
        }

        return $after;
    }

    /**
     * @param int|WC_Order $orderOrId
     */
    public function getOrderTracking($orderOrId): TrackingSummaryDTO
    {
        $order = $orderOrId instanceof WC_Order ? $orderOrId : wc_get_order((int) $orderOrId);

        if (!$order instanceof WC_Order) {
            return new TrackingSummaryDTO(0);
        }

        return $this->buildSummary($order);
    }

    /**
     * Sync tracking data for the order from AliExpress.
     *
     * AliNext (Lite version) updates tracking numbers, carrier and tracking status for every
     * order item that has an AliExpress order id, re-evaluates the order status
     * and returns the fresh tracking summary.
     *
     * @throws InvalidArgumentException When the order is not found.
     * @throws RuntimeException When the AliExpress sync service is unavailable.
     */
    public function syncOrderTracking(int $orderId): TrackingSummaryDTO
    {
        $order = wc_get_order($orderId);

        if (!$order instanceof WC_Order) {
            throw new InvalidArgumentException(
                sprintf('Order %d was not found.', $orderId)
            );
        }

        if ($this->WoocommerceService === null) {
            throw new RuntimeException('AliExpress order sync is not available.');
        }

        $this->WoocommerceService->syncOrderWithAliexpress($order);

        return $this->getOrderTracking($order);
    }

    public function buildSummary(WC_Order $order): TrackingSummaryDTO
    {
        $entries = [];
        $externalOrdersCount = 0;
        $itemsWithTracking = 0;
        $itemsShipped = 0;
        $itemsDelivered = 0;

        foreach ($order->get_items() as $item) {
            $a2wOrderItem = new WooCommerceOrderItem($item);
            $externalOrderId = (string) $a2wOrderItem->get_external_order_id();

            if ($externalOrderId === '') {
                continue;
            }

            $externalOrdersCount++;
            $trackingCodes = self::normalizeTrackingCodes($a2wOrderItem->get_tracking_codes());

            if (!empty($trackingCodes)) {
                $itemsWithTracking++;
            }

            if ($a2wOrderItem->is_delivered()) {
                $itemsDelivered++;
            } elseif ($a2wOrderItem->is_shipped()) {
                $itemsShipped++;
            }

            foreach ($trackingCodes as $trackingCode) {
                $entries[] = new TrackingEntryDTO(
                    (int) $order->get_id(),
                    (int) $item->get_id(),
                    $externalOrderId,
                    $trackingCode,
                    (string) $a2wOrderItem->get_carrier_name(),
                    (string) $a2wOrderItem->get_carrier_url(),
                    (string) $a2wOrderItem->get_tracking_status()
                );
            }
        }

        return new TrackingSummaryDTO(
            (int) $order->get_id(),
            $entries,
            $externalOrdersCount,
            $itemsWithTracking,
            $itemsShipped,
            $itemsDelivered
        );
    }

    /**
     * Dispatch the public tracking events. Called by AliNext (Lite version) after the data
     * was persisted. Add-ons must not dispatch these events themselves.
     */
    public function dispatchTrackingEvents(
        int $orderId,
        array $newCodes,
        TrackingSummaryDTO $before,
        TrackingSummaryDTO $after,
        array $changes = [],
        ?string $fromStatus = null,
        ?string $toStatus = null
    ): void {
        $newCodes = self::normalizeTrackingCodes($newCodes);

        if (!empty($newCodes)) {
            $this->safeDispatch(TrackingApi::ACTION_CODES_ADDED, [$orderId, $newCodes, $after]);
        }

        if (!empty($newCodes) || !empty($changes)) {
            $this->safeDispatch(TrackingApi::ACTION_TRACKING_UPDATED, [$orderId, $changes, $after]);
        }

        if ($fromStatus !== null && $toStatus !== null && $fromStatus !== $toStatus) {
            $this->safeDispatch(TrackingApi::ACTION_ORDER_STATUS_CHANGED, [$orderId, $fromStatus, $toStatus, $after]);
        }

        if (!$before->allShipped() && $after->allShipped()) {
            $this->safeDispatch(TrackingApi::ACTION_ORDER_SHIPPED, [$orderId, $after]);
        }

        if (!$before->allDelivered() && $after->allDelivered()) {
            $this->safeDispatch(TrackingApi::ACTION_ORDER_DELIVERED, [$orderId, $after]);
        }
    }

    /**
     * An add-on listener must never break the AliNext (Lite version) order sync.
     */
    private function safeDispatch(string $hook, array $args): void
    {
        try {
            do_action($hook, ...$args);
        } catch (\Throwable $e) {
            a2wl_print_throwable($e);
        }
    }

    /**
     * Remember that the store has at least one tracked order. Used to show the
     * tracking add-on promo only when tracking data actually exists.
     */
    public function recordTrackingPresence(int $orderId = 0): void
    {
        $stats = get_option(TrackingApi::OPTION_STATS, []);

        if (!is_array($stats)) {
            $stats = [];
        }

        $stats['initialized'] = true;
        $stats['orders_with_tracking'] = true;
        $stats['last_order_id'] = $orderId;
        $stats['updated_at'] = time();

        update_option(TrackingApi::OPTION_STATS, $stats, 'no');
    }

    /**
     * Whether the store has orders with tracking numbers. The value is cached
     * in an option and backfilled once for stores updated from older versions.
     */
    public function hasTrackedOrders(): bool
    {
        $stats = get_option(TrackingApi::OPTION_STATS, []);

        if (is_array($stats) && !empty($stats['initialized'])) {
            return !empty($stats['orders_with_tracking']);
        }

        $hasTrackedOrders = $this->detectExistingTracking();

        update_option(TrackingApi::OPTION_STATS, [
            'initialized' => true,
            'orders_with_tracking' => $hasTrackedOrders,
            'updated_at' => time(),
        ], 'no');

        return $hasTrackedOrders;
    }

    public function getAddonUrl(): string
    {
        $url = '';

        if (a2wl_check_defined('A2WL_TRACKING_ADDON_URL')) {
            $url = (string) A2WL_TRACKING_ADDON_URL;
        }

        if ($url === '') {
            $url = (string) get_option(TrackingApi::OPTION_ADDON_URL, '');
        }

        return (string) apply_filters(TrackingApi::FILTER_ADDON_URL, $url);
    }

    /**
     * One-time scan of existing order item meta for tracking numbers.
     */
    private function detectExistingTracking(): bool
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta " .
                "WHERE meta_key = %s AND meta_value <> '' LIMIT 50",
                Constants::order_item_tracking_data_meta()
            )
        );

        foreach ((array) $rows as $row) {
            $trackingData = maybe_unserialize($row);

            if (is_array($trackingData) && !empty($trackingData['tracking_codes'])) {
                return true;
            }
        }

        return false;
    }
}

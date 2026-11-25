<?php

/**
 * Public contract between AliNext (Lite version) and order tracking add-ons.
 *
 * Add-ons should rely on this class constants, on the public helper functions
 * (a2wl_tracking_*) and on the events listed below. Do not depend on internal
 * classes, meta keys or on the legacy wcae_* hook.
 *
 * @author Ali2Woo Team
 */

namespace AliNext_Lite;;

final class TrackingApi
{
    /**
     * Version of the tracking integration API. Bump when the public API changes.
     */
    public const VERSION = '1.2';

    /* Actions */

    /**
     * Fired on init once all plugins are loaded. Tracking add-ons register
     * their provider here via a2wl_tracking_register_provider().
     */
    public const ACTION_PROVIDERS_INIT = 'a2wl_tracking_providers_init';

    /**
     * Fired after new tracking numbers were stored for an order.
     *
     * @param int                $orderId
     * @param string[]           $newCodes Only codes that were not present before.
     * @param TrackingSummaryDTO $summary
     */
    public const ACTION_CODES_ADDED = 'a2wl_tracking_codes_added';

    /**
     * Fired when tracking data of an order changed (codes, carrier or status).
     *
     * @param int                $orderId
     * @param array              $changes
     * @param TrackingSummaryDTO $summary
     */
    public const ACTION_TRACKING_UPDATED = 'a2wl_tracking_updated';

    /**
     * Fired after AliNext (Lite version) changed the WooCommerce order status because of
     * tracking progress.
     *
     * @param int                $orderId
     * @param string             $fromStatus
     * @param string             $toStatus
     * @param TrackingSummaryDTO $summary
     */
    public const ACTION_ORDER_STATUS_CHANGED = 'a2wl_order_tracking_status_changed';

    /**
     * Fired once, on the transition to "all order items are shipped".
     *
     * @param int                $orderId
     * @param TrackingSummaryDTO $summary
     */
    public const ACTION_ORDER_SHIPPED = 'a2wl_order_shipped';

    /**
     * Fired once, on the transition to "all order items are delivered".
     *
     * @param int                $orderId
     * @param TrackingSummaryDTO $summary
     */
    public const ACTION_ORDER_DELIVERED = 'a2wl_order_delivered';

    /* Filters */

    /**
     * Allows to enable/disable the legacy wcae_after_add_tracking_code hook.
     * By default it is disabled when a tracking provider with the "emails"
     * capability is registered.
     */
    public const FILTER_LEGACY_HOOK_ENABLED = 'a2wl_enable_legacy_tracking_hook';

    /**
     * Filters the add-on URL used by the order page promo.
     */
    public const FILTER_ADDON_URL = 'a2wl_tracking_addon_url';

    /* Options */

    public const OPTION_STATS = 'a2wl_tracking_stats';
    public const OPTION_ADDON_URL = 'a2wl_tracking_addon_url';

    /* User meta */

    public const USER_META_LEGACY_CONFLICT_DISMISSED = '_a2w_tracking_legacy_conflict_dismissed';
}

<?php

/**
 * Contract for order tracking add-ons that integrate with AliNext (Lite version).
 *
 * @author Ali2Woo Team
 */

namespace AliNext_Lite;;

interface TrackingProviderInterface
{
    /** The provider sends tracking notifications to customers. */
    public const CAPABILITY_EMAILS = 'emails';

    /** The provider registers its own WooCommerce order statuses. */
    public const CAPABILITY_ORDER_STATUSES = 'order_statuses';

    /** The provider lets a store manager add tracking numbers manually. */
    public const CAPABILITY_MANUAL_TRACKING = 'manual_tracking';

    /**
     * Unique provider id, for example "alinext-lite-order-tracking".
     */
    public function getId(): string;

    /**
     * Human readable provider name for the admin UI.
     */
    public function getTitle(): string;

    /**
     * @return string[] List of self::CAPABILITY_* values.
     */
    public function getCapabilities(): array;
}

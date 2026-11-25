<?php

/**
 * Order page promo for the AliNext (Lite version) Order Tracking add-on.
 *
 * The promo is shown only when the store already has tracking numbers and no
 * tracking provider with the "emails" capability is registered.
 *
 * @author Ali2Woo Team
 * @autoload: a2wl_admin_init
 */

namespace AliNext_Lite;;

class TrackingAddonPromoController
{
    private const DISMISS_QUERY_ARG = 'a2wl_dismiss_tracking_notice';
    private const DISMISS_NONCE_ACTION = 'a2wl_dismiss_tracking_notice';
    private const NOTICE_CONFLICT = 'conflict';

    public function __construct()
    {
        add_action('admin_init', [$this, 'maybeDismiss']);
        add_action('admin_notices', [$this, 'renderNotice']);
    }

    public function maybeDismiss(): void
    {
        if (!isset($_GET[self::DISMISS_QUERY_ARG])) {
            return;
        }

        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        check_admin_referer(self::DISMISS_NONCE_ACTION);

        $notice = sanitize_key(wp_unslash($_GET[self::DISMISS_QUERY_ARG]));

        if ($notice !== self::NOTICE_CONFLICT) {
            return;
        }

        update_user_meta(get_current_user_id(), TrackingApi::USER_META_LEGACY_CONFLICT_DISMISSED, time());

        wp_safe_redirect(remove_query_arg([self::DISMISS_QUERY_ARG, '_wpnonce']));
        exit;
    }

    public function renderNotice(): void
    {
        if (EditionHelper::isLite()) {
            return;
        }

        if (!is_admin() || is_network_admin() || !current_user_can('manage_woocommerce')) {
            return;
        }

        if (!$this->isOrdersScreen()) {
            return;
        }

        $registry = TrackingProviderRegistry::getInstance();
        $hasEmailProvider = $registry->hasCapability(TrackingProviderInterface::CAPABILITY_EMAILS);
        $legacyActive = Utils::wcae_strack_active();

        if ($legacyActive && $hasEmailProvider) {
            if (!$this->isDismissed(TrackingApi::USER_META_LEGACY_CONFLICT_DISMISSED)) {
                $this->renderConflictNotice();
            }

            return;
        }

        if ($legacyActive || $hasEmailProvider) {
            return;
        }

        $TrackingService = a2wl_tracking_service();

        if (!$TrackingService->hasTrackedOrders()) {
            return;
        }

        $addonUrl = $TrackingService->getAddonUrl();

        if ($addonUrl === '') {
            return;
        }

        $this->renderPromoNotice($addonUrl);
    }

    private function isOrdersScreen(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if (!$screen) {
            return false;
        }

        return in_array($screen->id, ['edit-shop_order', 'woocommerce_page_wc-orders'], true);
    }

    private function isDismissed(string $metaKey): bool
    {
        return (bool) get_user_meta(get_current_user_id(), $metaKey, true);
    }

    private function dismissUrl(string $notice): string
    {
        return wp_nonce_url(
            add_query_arg(self::DISMISS_QUERY_ARG, $notice),
            self::DISMISS_NONCE_ACTION
        );
    }

    private function renderPromoNotice(string $addonUrl): void
    {
        $url = add_query_arg(
            [
                'utm_source' => 'alinext-lite',
                'utm_medium' => 'plugin_promo',
                'utm_campaign' => 'order_tracking',
            ],
            $addonUrl
        );

        echo '<div class="notice notice-info a2wl-tracking-promo">';
        echo '<p><strong>' .
            esc_html__('Customers don\'t receive tracking numbers by email.', 'ali2woo') .
            '</strong> ';
        echo esc_html__('Our Order Tracking add-on sends them automatically when an order ships.', 'ali2woo') . ' ';
        echo '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">';
        echo esc_html__('Learn more about this add-on.', 'ali2woo');
        echo '</a></p>';
        echo '</div>';
    }

    private function renderConflictNotice(): void
    {
        echo '<div class="notice notice-warning a2wl-tracking-conflict">';
        echo '<p><strong>' . esc_html__('Two tracking plugins are active.', 'ali2woo') . '</strong> ';
        echo esc_html__(
            'A legacy tracking plugin and a new tracking add-on are enabled at the same time.',
            'ali2woo'
        ) . ' ';
        echo '<a href="' . esc_url(admin_url('plugins.php')) . '">';
        echo esc_html__('Deactivate the legacy plugin', 'ali2woo');
        echo '</a> ';
        echo esc_html__('to avoid duplicate tracking emails.', 'ali2woo') . '</p>';
        echo '<p>';
        echo '<a href="' . esc_url($this->dismissUrl(self::NOTICE_CONFLICT)) . '">';
        echo esc_html__('Dismiss', 'ali2woo');
        echo '</a>';
        echo '</p>';
        echo '</div>';
    }
}

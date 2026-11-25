<?php

/**
 * Fires the public tracking providers init action once all plugins are loaded.
 *
 * @author Ali2Woo Team
 * @autoload: a2wl_init
 */

namespace AliNext_Lite;;

class TrackingInitController
{
    public function __construct()
    {
        add_action('init', [$this, 'initProviders'], 1);
    }

    public function initProviders(): void
    {
        do_action(TrackingApi::ACTION_PROVIDERS_INIT);
    }
}

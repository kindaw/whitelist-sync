<?php

namespace Kindaw\WhitelistSync\Providers;

use App\Models\Subuser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Pelican loads every class in src/Providers/, plus the plugin's lang, views and migrations. */
class WhitelistSyncPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerPermissions();
    }

    public function boot(): void
    {
        // shortcut: trusts CF-Connecting-IP from anyone, fine while the panel is only reachable through the Cloudflare Tunnel.
        RateLimiter::for('whitelist-sync', fn (Request $r) => Limit::perMinute(30)->by($r->header('CF-Connecting-IP') ?: $r->ip()));
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
    }

    /** Subuser permissions whitelist.view / whitelist.manage. Owners and admins always pass. */
    protected function registerPermissions(): void
    {
        Subuser::registerCustomPermissions(
            name: 'whitelist',
            permissions: ['view', 'manage'],
            translationPrefix: 'whitelist-sync::permissions',
            icon: 'tabler-list-check',
        );
    }
}

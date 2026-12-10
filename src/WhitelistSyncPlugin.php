<?php

namespace Kindaw\WhitelistSync;

use Filament\Contracts\Plugin;
use Filament\Panel;

/** Pelican does not discover plugin pages by itself, so register the server page here. */
class WhitelistSyncPlugin implements Plugin
{
    public function getId(): string
    {
        return 'whitelist-sync';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'server') {
            $panel->pages([Filament\Server\Pages\Whitelist::class]);
        }
    }

    public function boot(Panel $panel): void {}
}

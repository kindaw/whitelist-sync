<x-filament-panels::page>
    <style>
        .ws-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .ws-table th, .ws-table td { text-align: left; padding: .5rem .5rem; border-bottom: 1px solid rgb(128 128 128 / .2); vertical-align: middle; }
        .ws-table th { font-weight: 600; opacity: .7; }
        .ws-row { display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end; }
        .ws-muted { opacity: .65; font-size: .8rem; }
        .ws-mono { font-family: ui-monospace, monospace; }
        .ws-input { min-width: 12rem; }
    </style>

    @if ($error)
        <x-filament::section>
            <p style="color: var(--danger-600, #dc2626)">{{ $error }}</p>
        </x-filament::section>
    @endif

    {{-- Players: straight from whitelist.json --}}
    <x-filament::section :heading="__('whitelist-sync::ui.players', ['count' => count($players)])">
        @if ($canManage)
            <form wire:submit="addPlayer" class="ws-row" style="margin-bottom: 1rem">
                <label class="ws-input">
                    <span class="ws-muted">{{ __('whitelist-sync::ui.name') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="newName" maxlength="16" required autocomplete="off" />
                    </x-filament::input.wrapper>
                </label>
                <label class="ws-input">
                    <span class="ws-muted">{{ __('whitelist-sync::ui.note') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="newNote" maxlength="200" />
                    </x-filament::input.wrapper>
                </label>
                <x-filament::button type="submit" icon="tabler-plus">{{ __('whitelist-sync::ui.add') }}</x-filament::button>
                @if ($enabled)
                    <x-filament::button type="button" color="danger" wire:click="setWhitelist(false)" icon="tabler-lock-open"
                        wire:confirm="{{ __('whitelist-sync::ui.turn_off_confirm') }}">{{ __('whitelist-sync::ui.turn_off') }}</x-filament::button>
                @else
                    <x-filament::button type="button" color="success" wire:click="setWhitelist(true)" icon="tabler-lock"
                        wire:confirm="{{ __('whitelist-sync::ui.turn_on_confirm') }}">{{ __('whitelist-sync::ui.turn_on') }}</x-filament::button>
                @endif
                <x-filament::badge :color="$enabled ? 'success' : 'gray'">{{ __($enabled ? 'whitelist-sync::ui.is_on' : ($enabled === null ? 'whitelist-sync::ui.is_unknown' : 'whitelist-sync::ui.is_off')) }}</x-filament::badge>
            </form>
        @endif

        @if (count($players) === 0)
            <p class="ws-muted">{{ __('whitelist-sync::ui.empty') }}</p>
        @else
            <table class="ws-table">
                <thead><tr>
                    <th>{{ __('whitelist-sync::ui.name') }}</th>
                    <th>{{ __('whitelist-sync::ui.added') }}</th>
                    <th>{{ __('whitelist-sync::ui.note') }}</th>
                    <th></th>
                </tr></thead>
                <tbody>
                @foreach ($players as $p)
                    <tr wire:key="p-{{ $p['uuid'] }}">
                        <td>{{ $p['name'] }}<div class="ws-muted ws-mono">{{ $p['uuid'] }}</div></td>
                        <td>
                            @if ($p['info'])
                                {{ $p['info']->added_by ? ($users[$p['info']->added_by] ?? '#'.$p['info']->added_by) : __('whitelist-sync::ui.launcher') }}
                                <div class="ws-muted">{{ $p['info']->created_at?->diffForHumans() }}</div>
                            @else
                                <span class="ws-muted">{{ __('whitelist-sync::ui.outside') }}</span>
                            @endif
                        </td>
                        <td>{{ $p['info']?->note }}</td>
                        <td style="text-align: right">
                            @if ($canManage)
                                <x-filament::button size="sm" color="danger" wire:click="removePlayer('{{ $p['uuid'] }}')"
                                    wire:confirm="{{ __('whitelist-sync::ui.remove_confirm', ['name' => $p['name']]) }}">{{ __('whitelist-sync::ui.remove') }}</x-filament::button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    {{-- Requests from the launcher --}}
    @if ($pending->isNotEmpty() || $denied->isNotEmpty())
        <x-filament::section :heading="__('whitelist-sync::ui.requests', ['count' => $pending->count()])">
            <table class="ws-table">
                <tbody>
                @foreach ($pending->concat($denied) as $r)
                    <tr wire:key="r-{{ $r->id }}">
                        <td>{{ $r->name }}<div class="ws-muted ws-mono">{{ $r->uuid }}</div></td>
                        <td>
                            <x-filament::badge :color="$r->status === 'pending' ? 'warning' : 'danger'">{{ __('whitelist-sync::ui.status_'.$r->status) }}</x-filament::badge>
                            <div class="ws-muted">{{ $r->updated_at?->diffForHumans() }}</div>
                        </td>
                        <td style="text-align: right">
                            @if ($canManage)
                                @if ($r->status === 'pending')
                                    <x-filament::button size="sm" color="success" wire:click="approve({{ $r->id }})">{{ __('whitelist-sync::ui.approve') }}</x-filament::button>
                                    <x-filament::button size="sm" color="danger" wire:click="deny({{ $r->id }})">{{ __('whitelist-sync::ui.deny') }}</x-filament::button>
                                @else
                                    <x-filament::button size="sm" color="gray" wire:click="forget({{ $r->id }})">{{ __('whitelist-sync::ui.clear_deny') }}</x-filament::button>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif

    @if ($canManage)
        {{-- Launcher API --}}
        <x-filament::section :heading="__('whitelist-sync::ui.launcher_api')">
            <form wire:submit="saveSettings" class="ws-row">
                <label style="display: flex; gap: .5rem; align-items: center">
                    <x-filament::input.checkbox wire:model="apiEnabled" />
                    {{ __('whitelist-sync::ui.api_enabled') }}
                </label>
                <label class="ws-input">
                    <span class="ws-muted">{{ __('whitelist-sync::ui.slug') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="slugInput" maxlength="40" placeholder="{{ $shortId }}" />
                    </x-filament::input.wrapper>
                </label>
                <x-filament::button type="submit">{{ __('whitelist-sync::ui.save') }}</x-filament::button>
            </form>
            @error('slugInput') <p style="color: var(--danger-600, #dc2626)">{{ $message }}</p> @enderror
            <p class="ws-muted ws-mono" style="margin-top: .75rem">{{ $apiBase }}</p>
        </x-filament::section>

        {{-- Invite codes --}}
        <x-filament::section :heading="__('whitelist-sync::ui.codes')">
            <form wire:submit="createCode" class="ws-row" style="margin-bottom: 1rem">
                <label>
                    <span class="ws-muted">{{ __('whitelist-sync::ui.uses') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" wire:model="codeUses" min="1" max="1000" required />
                    </x-filament::input.wrapper>
                </label>
                <label>
                    <span class="ws-muted">{{ __('whitelist-sync::ui.days') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" wire:model="codeDays" min="1" max="365" />
                    </x-filament::input.wrapper>
                </label>
                <x-filament::button type="submit" icon="tabler-ticket">{{ __('whitelist-sync::ui.new_code') }}</x-filament::button>
            </form>
            @if ($codes->isNotEmpty())
                <table class="ws-table">
                    <tbody>
                    @foreach ($codes as $c)
                        <tr wire:key="c-{{ $c->id }}">
                            <td class="ws-mono" style="font-size: 1rem">{{ $c->code }}</td>
                            <td>{{ __('whitelist-sync::ui.uses_left', ['n' => $c->uses_left]) }}</td>
                            <td class="ws-muted">{{ $c->expires_at ? __('whitelist-sync::ui.expires', ['when' => $c->expires_at->diffForHumans()]) : __('whitelist-sync::ui.no_expiry') }}</td>
                            <td style="text-align: right">
                                <x-filament::button size="sm" color="gray" wire:click="deleteCode({{ $c->id }})">{{ __('whitelist-sync::ui.delete') }}</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>

<?php

namespace Kindaw\WhitelistSync\Filament\Server\Pages;

use App\Models\Server;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Kindaw\WhitelistSync\Models\Code;
use Kindaw\WhitelistSync\Models\Player;
use Kindaw\WhitelistSync\Models\Setting;
use Kindaw\WhitelistSync\Services\Mojang;
use Kindaw\WhitelistSync\Services\Whitelist as WhitelistFile;
use RuntimeException;

/**
 * The Whitelist page of a Minecraft server. Every Livewire action checks the permission again on the
 * server side, for the server of this page, because the browser can call public methods with anything.
 */
class Whitelist extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'tabler-list-check';

    protected static ?string $slug = 'whitelist';

    protected static ?int $navigationSort = 32;

    protected string $view = 'whitelist-sync::whitelist';

    public string $newName = '';

    public string $newNote = '';

    public string $slugInput = '';

    public bool $apiEnabled = false;

    public int $codeUses = 1;

    public ?int $codeDays = null;

    public static function getNavigationLabel(): string
    {
        return (string) __('whitelist-sync::ui.nav');
    }

    public function getTitle(): string|Htmlable
    {
        return (string) __('whitelist-sync::ui.nav');
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();
        $user = auth()->user();
        $tags = array_map('strtolower', (array) ($server?->egg?->tags ?? []));

        return $server instanceof Server && $user !== null
            && in_array('minecraft', $tags, true)
            && (bool) $user->can('whitelist.view', $server);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $setting = Setting::query()->find($this->server()->id);
        $this->slugInput = (string) ($setting?->slug ?? '');
        $this->apiEnabled = (bool) ($setting?->api_enabled ?? false);
    }

    // ------------------------------------------------------------------ actions (whitelist.manage)

    public function addPlayer(): void
    {
        $this->allowManage();
        $this->attempt(function () {
            $profile = app(Mojang::class)->lookup(trim($this->newName));
            if ($profile === null) {
                $this->notify(__('whitelist-sync::ui.not_found', ['name' => $this->newName]), 'danger');

                return;
            }
            $this->file()->add($this->server(), $profile['uuid'], $profile['name']);
            $this->remember($profile['uuid'], $profile['name'], trim($this->newNote) ?: null);
            $this->reset('newName', 'newNote');
            $this->notify(__('whitelist-sync::ui.added', ['name' => $profile['name']]));
        });
    }

    public function removePlayer(string $uuid): void
    {
        $this->allowManage();
        $this->attempt(function () use ($uuid) {
            $entry = collect($this->file()->read($this->server()))->first(fn ($e) => strcasecmp($e['uuid'], $uuid) === 0);
            if ($entry === null) {
                return;
            }
            $name = $entry['name'];
            $this->file()->remove($this->server(), $uuid, $name);
            $this->rows()->where('uuid', $uuid)->delete();
            $this->notify(__('whitelist-sync::ui.removed', ['name' => $name]));
        });
    }

    public function approve(int $rowId): void
    {
        $this->allowManage();
        $row = $this->rows()->findOrFail($rowId);
        $this->attempt(function () use ($row) {
            $this->file()->add($this->server(), $row->uuid, $row->name);
            $row->update(['status' => 'whitelisted', 'added_by' => auth()->id()]);
            $this->notify(__('whitelist-sync::ui.added', ['name' => $row->name]));
        });
    }

    public function deny(int $rowId): void
    {
        $this->allowManage();
        $this->rows()->findOrFail($rowId)->update(['status' => 'denied']);
    }

    /** Clears a pending or denied request, so the player can ask again. */
    public function forget(int $rowId): void
    {
        $this->allowManage();
        $this->rows()->findOrFail($rowId)->delete();
    }

    public function createCode(): void
    {
        $this->allowManage();
        $this->validate(['codeUses' => 'required|integer|min:1|max:1000', 'codeDays' => 'nullable|integer|min:1|max:365']);
        Code::query()->create([
            'server_id' => $this->server()->id,
            'code' => strtoupper(Str::random(8)),
            'uses_left' => $this->codeUses,
            'expires_at' => $this->codeDays ? now()->addDays($this->codeDays) : null,
            'created_by' => auth()->id(),
        ]);
    }

    public function deleteCode(int $id): void
    {
        $this->allowManage();
        Code::query()->where('server_id', $this->server()->id)->whereKey($id)->delete();
    }

    public function saveSettings(): void
    {
        $this->allowManage();
        $id = $this->server()->id;
        $this->slugInput = trim($this->slugInput);
        $this->validate(['slugInput' => 'nullable|regex:/^[A-Za-z0-9_-]{1,40}$/|unique:ws_settings,slug,'.$id.',server_id']);
        Setting::query()->updateOrCreate(['server_id' => $id], ['slug' => $this->slugInput ?: null, 'api_enabled' => $this->apiEnabled]);
        $this->notify(__('whitelist-sync::ui.saved'));
    }

    /** Vanilla saves white-list= to server.properties itself when this runs, so the page reads the state back from there. */
    public function setWhitelist(bool $on): void
    {
        $this->allowManage();
        $this->file()->console($this->server(), $on ? 'whitelist on' : 'whitelist off');
        $this->notify(__($on ? 'whitelist-sync::ui.turned_on' : 'whitelist-sync::ui.turned_off'));
    }

    // ------------------------------------------------------------------

    public function render(): \Illuminate\Contracts\View\View
    {
        abort_unless(static::canAccess(), 403);
        $server = $this->server();
        $info = $this->rows()->get()->keyBy(fn ($r) => strtolower($r->uuid));

        $error = null;
        $enabled = null;
        try {
            $list = $this->file()->read($server);
            $enabled = $this->file()->enabled($server);
        } catch (RuntimeException $e) {
            $list ??= [];
            $error = $e->getMessage();
        }

        // parent::render() keeps Filament's panel layout; a bare view() falls back to Livewire's missing "layouts::app".
        return parent::render()->with([
            'players' => array_map(function ($e) use ($info) {
                $row = $info->get(strtolower($e['uuid']));

                return [...$e, 'info' => $row?->status === 'whitelisted' ? $row : null];
            }, $list),
            'users' => \App\Models\User::query()->whereIn('id', $info->pluck('added_by')->filter())->pluck('username', 'id'),
            'pending' => $info->where('status', 'pending')->values(),
            'denied' => $info->where('status', 'denied')->values(),
            'codes' => Code::query()->where('server_id', $server->id)->latest()->get(),
            'error' => $error,
            'enabled' => $enabled,
            'canManage' => $this->canManage(),
            'shortId' => $server->uuid_short,
            'apiBase' =>url('whitelist/v1/'.($this->slugInput ?: $server->uuid_short)),
        ]);
    }

    private function server(): Server
    {
        $server = Filament::getTenant();
        abort_unless($server instanceof Server, 404);

        return $server;
    }

    private function rows(): \Illuminate\Database\Eloquent\Builder
    {
        return Player::query()->where('server_id', $this->server()->id);
    }

    private function remember(string $uuid, string $name, ?string $note): void
    {
        Player::query()->updateOrCreate(
            ['server_id' => $this->server()->id, 'uuid' => $uuid],
            ['name' => $name, 'status' => 'whitelisted', 'added_by' => auth()->id(), 'note' => $note],
        );
    }

    private function file(): WhitelistFile
    {
        return app(WhitelistFile::class);
    }

    private function canManage(): bool
    {
        return (bool) auth()->user()?->can('whitelist.manage', $this->server());
    }

    private function allowManage(): void
    {
        abort_unless(static::canAccess() && $this->canManage(), 403);
    }

    private function attempt(callable $fn): void
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            $this->notify($e->getMessage(), 'danger');
        }
    }

    private function notify(string $text, string $kind = 'success'): void
    {
        $n = Notification::make()->title($text);
        $kind === 'danger' ? $n->danger() : $n->success();
        $n->send();
    }
}

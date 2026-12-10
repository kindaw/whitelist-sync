<?php

namespace Kindaw\WhitelistSync\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * whitelist.json on the game server is the truth. Every change is read, edit, write, then "whitelist reload",
 * under a per-server lock so the page and the launcher API never overwrite each other.
 */
class Whitelist
{
    public const FILE = 'whitelist.json';

    /** @return list<array{uuid: string, name: string}> */
    public function read(Server $server): array
    {
        return self::parse($this->fetch($server));
    }

    public function contains(Server $server, string $uuid): bool
    {
        return in_array(strtolower($uuid), array_map(fn ($e) => strtolower($e['uuid']), $this->read($server)), true);
    }

    public function add(Server $server, string $uuid, string $name): void
    {
        $this->change($server, fn (array $list) => self::with($list, $uuid, $name));
    }

    /** Removes the player and kicks them if online (harmless when they are not). */
    public function remove(Server $server, string $uuid, string $name): void
    {
        $this->change($server, fn (array $list) => self::without($list, $uuid));
        $this->console($server, 'kick '.$name);
    }

    /** white-list= in server.properties: true/false, or null when the file or line is missing. */
    public function enabled(Server $server): ?bool
    {
        preg_match('/^\s*white-list\s*=\s*(\w+)/m', (string) $this->fetch($server, 'server.properties'), $m);

        return isset($m[1]) ? strtolower($m[1]) === 'true' : null;
    }

    /** Sends a console line; an offline server just ignores it. */
    public function console(Server $server, string $command): void
    {
        try {
            $server->send($command);
        } catch (\Throwable) {
            // 502 from Wings means the server is not running: nothing to reload.
        }
    }

    // ------------------------------------------------------------------ pure helpers (unit tested)

    /** @return list<array<string, mixed>> a missing file (null) is an empty list; a broken file throws so we never overwrite it */
    public static function parse(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }
        $list = json_decode($raw, true);
        if (! is_array($list) || ! array_is_list($list)) {
            throw new RuntimeException(__('whitelist-sync::ui.broken_file'));
        }

        return array_values(array_filter($list, fn ($e) => is_array($e) && isset($e['uuid'], $e['name'])));
    }

    public static function with(array $list, string $uuid, string $name): array
    {
        return [...self::without($list, $uuid), ['uuid' => strtolower($uuid), 'name' => $name]];
    }

    public static function without(array $list, string $uuid): array
    {
        return array_values(array_filter($list, fn ($e) => strtolower($e['uuid']) !== strtolower($uuid)));
    }

    public static function encode(array $list): string
    {
        return json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }

    // ------------------------------------------------------------------ Wings (replaced in tests)

    protected function change(Server $server, callable $edit): void
    {
        try {
            Cache::lock('ws:file:'.$server->id, 15)->block(10, function () use ($server, $edit) {
                $this->store($server, self::encode($edit($this->read($server))));
            });
        } catch (LockTimeoutException $e) {
            throw new RuntimeException(__('whitelist-sync::ui.busy'), 0, $e);
        }
        $this->console($server, 'whitelist reload');
    }

    protected function fetch(Server $server, string $file = self::FILE): ?string
    {
        try {
            return $this->repo($server)->getHttpClient()
                ->get("/api/servers/{$server->uuid}/files/contents", ['file' => $file])
                ->throw()->body();
        } catch (RequestException $e) {
            if ($e->response->status() === 404) {
                return null;
            }
            throw new RuntimeException(__('whitelist-sync::ui.wings_error', ['status' => $e->response->status()]), 0, $e);
        } catch (ConnectionException $e) {
            throw new RuntimeException(__('whitelist-sync::ui.wings_unreachable'), 0, $e);
        }
    }

    protected function store(Server $server, string $content): void
    {
        try {
            $this->repo($server)->getHttpClient()
                ->withQueryParameters(['file' => self::FILE])
                ->withBody($content, 'text/plain')
                ->post("/api/servers/{$server->uuid}/files/write")
                ->throw();
        } catch (RequestException $e) {
            throw new RuntimeException(__('whitelist-sync::ui.wings_error', ['status' => $e->response->status()]), 0, $e);
        } catch (ConnectionException $e) {
            throw new RuntimeException(__('whitelist-sync::ui.wings_unreachable'), 0, $e);
        }
    }

    private function repo(Server $server): DaemonFileRepository
    {
        return app(DaemonFileRepository::class)->setServer($server);
    }
}

<?php

namespace Kindaw\WhitelistSync\Http;

use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Kindaw\WhitelistSync\Models\Code;
use Kindaw\WhitelistSync\Models\Player;
use Kindaw\WhitelistSync\Models\Setting;
use Kindaw\WhitelistSync\Services\Mojang;
use Kindaw\WhitelistSync\Services\Whitelist;
use RuntimeException;

/**
 * Launcher API (see API.md). The player proves who they are with Mojang's own handshake:
 * we hand out a random serverId, the launcher calls sessionserver /join with it, and we ask Mojang
 * hasJoined. The player's access token never reaches the panel.
 */
class ApiController
{
    private const CHALLENGE_TTL = 120;

    private const SESSION_TTL = 300;

    public function __construct(private Whitelist $whitelist, private Mojang $mojang) {}

    public function challenge(string $id): JsonResponse
    {
        $server = $this->server($id);
        $serverId = bin2hex(random_bytes(20));
        Cache::put('ws:chal:'.$serverId, $server->id, self::CHALLENGE_TTL);

        return response()->json(['serverId' => $serverId, 'expires_in' => self::CHALLENGE_TTL]);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        $server = $this->server($id);
        $player = $this->player($request, $server);

        return $this->guard(fn () => $this->statusOf($server, $player));
    }

    public function request(Request $request, string $id): JsonResponse
    {
        $server = $this->server($id);
        $player = $this->player($request, $server);

        return $this->guard(function () use ($server, $player) {
            $status = $this->statusOf($server, $player);
            if ($status['status'] === 'none') {
                // updateOrCreate: a stale "whitelisted" row stays behind when someone was removed in-game.
                Player::query()->updateOrCreate(
                    ['server_id' => $server->id, 'uuid' => $player['uuid']],
                    ['name' => $player['name'], 'status' => 'pending'],
                );
                $status['status'] = 'pending';
            }

            return $status;
        });
    }

    public function redeem(Request $request, string $id): JsonResponse
    {
        $server = $this->server($id);
        $player = $this->player($request, $server);
        $code = strtoupper(trim((string) $request->input('code')));

        return $this->guard(function () use ($server, $player, $code) {
            if ($this->whitelist->contains($server, $player['uuid'])) {
                return ['status' => 'whitelisted', ...$player];
            }
            // One atomic UPDATE, so two players can never both use the last use of a code.
            $used = Code::query()->where('server_id', $server->id)->where('code', $code)->where('uses_left', '>', 0)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->decrement('uses_left');
            if ($used === 0) {
                return response()->json(['error' => 'invalid_code'], 422);
            }
            try {
                $this->whitelist->add($server, $player['uuid'], $player['name']);
            } catch (RuntimeException $e) {
                Code::query()->where('server_id', $server->id)->where('code', $code)->increment('uses_left');
                throw $e;
            }
            Player::query()->updateOrCreate(
                ['server_id' => $server->id, 'uuid' => $player['uuid']],
                ['name' => $player['name'], 'status' => 'whitelisted', 'note' => 'Invite code '.$code],
            );

            return ['status' => 'whitelisted', ...$player];
        });
    }

    // ------------------------------------------------------------------

    /** The server by custom slug or Pelican short id; 404 unless its launcher API is switched on. */
    private function server(string $id): Server
    {
        $setting = Setting::query()->where('slug', $id)->first();
        if ($setting === null && ($s = Server::query()->where('uuid_short', $id)->first())) {
            $setting = Setting::query()->find($s->id);
        }
        abort_unless($setting?->api_enabled, 404);

        return Server::query()->findOrFail($setting->server_id);
    }

    /**
     * The verified player for this request (name + serverId). A verified serverId is reused for 5 minutes,
     * because Mojang's hasJoined only answers for about 30 seconds after /join.
     *
     * @return array{uuid: string, name: string}
     */
    private function player(Request $request, Server $server): array
    {
        $name = (string) $request->input('name');
        $serverId = (string) $request->input('serverId');
        abort_unless(preg_match('/^[0-9a-f]{40}$/', $serverId) && Mojang::validName($name), 422, 'name and serverId required');

        $session = Cache::get('ws:sess:'.$serverId);
        if (is_array($session) && $session['server'] === $server->id && strcasecmp($session['name'], $name) === 0) {
            return ['uuid' => $session['uuid'], 'name' => $session['name']];
        }

        // Only a serverId we issued for this server counts, or another site could replay a player's /join.
        abort_unless(Cache::get('ws:chal:'.$serverId) === $server->id, 401, 'unknown or expired challenge');
        try {
            $profile = $this->mojang->hasJoined($name, $serverId);
        } catch (RuntimeException $e) {
            report($e);
            abort(response()->json(['error' => 'mojang_unreachable'], 503));
        }
        abort_unless($profile !== null, 401, 'Mojang did not confirm the join');

        Cache::forget('ws:chal:'.$serverId);
        Cache::put('ws:sess:'.$serverId, [...$profile, 'server' => $server->id], self::SESSION_TTL);

        return $profile;
    }

    /** @return array{status: string, uuid: string, name: string} */
    private function statusOf(Server $server, array $player): array
    {
        $row = Player::query()->where('server_id', $server->id)->where('uuid', $player['uuid'])->first();
        $row?->update(['name' => $player['name']]); // keep the name fresh after a rename
        $status = match (true) {
            $this->whitelist->contains($server, $player['uuid']) => 'whitelisted',
            $row?->status === 'pending', $row?->status === 'denied' => $row->status,
            default => 'none',
        };

        return ['status' => $status, ...$player];
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            $out = $fn();
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['error' => 'server_unreachable'], 503);
        }

        return $out instanceof JsonResponse ? $out : response()->json($out);
    }
}

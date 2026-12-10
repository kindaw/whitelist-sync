<?php

namespace Kindaw\WhitelistSync\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Mojang's public APIs. Both return a dashed lowercase UUID and the exact-case name, or null; they throw when Mojang is down. */
class Mojang
{
    /** @return array{uuid: string, name: string}|null */
    public function lookup(string $name): ?array
    {
        if (! self::validName($name)) {
            return null;
        }
        $r = self::get('https://api.mojang.com/users/profiles/minecraft/'.$name);

        return $r->successful() ? self::profile($r->json()) : null;
    }

    /**
     * The handshake check: did this player call sessionserver /join with this serverId in the last ~30 s?
     *
     * @return array{uuid: string, name: string}|null
     */
    public function hasJoined(string $name, string $serverId): ?array
    {
        if (! self::validName($name)) {
            return null;
        }
        $r = self::get('https://sessionserver.mojang.com/session/minecraft/hasJoined', [
            'username' => $name,
            'serverId' => $serverId,
        ]);

        return $r->status() === 200 ? self::profile($r->json()) : null;
    }

    /** Down or rate limited is not the same answer as "no such player". */
    private static function get(string $url, array $query = []): Response
    {
        try {
            $r = Http::timeout(10)->get($url, $query);
        } catch (ConnectionException $e) {
            throw new RuntimeException(__('whitelist-sync::ui.mojang_error'), 0, $e);
        }
        if ($r->serverError() || $r->tooManyRequests()) {
            throw new RuntimeException(__('whitelist-sync::ui.mojang_error'));
        }

        return $r;
    }

    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_]{3,16}$/', $name);
    }

    /** @return array{uuid: string, name: string}|null */
    private static function profile(mixed $json): ?array
    {
        $id = is_array($json) ? (string) ($json['id'] ?? '') : '';
        if (! preg_match('/^[0-9a-f]{32}$/i', $id)) {
            return null;
        }
        $id = strtolower($id);

        return [
            'uuid' => substr($id, 0, 8).'-'.substr($id, 8, 4).'-'.substr($id, 12, 4).'-'.substr($id, 16, 4).'-'.substr($id, 20),
            'name' => (string) ($json['name'] ?? ''),
        ];
    }
}

# Whitelist Sync

A [Pelican Panel](https://pelican.dev) plugin that manages a Minecraft server's `whitelist.json` from a panel tab. It also has a small API, so a custom launcher can let players check their status, ask for access, or use an invite code.

`whitelist.json` on the game server is the source of truth. The plugin database only keeps extra information: requests and denials, invite codes, and per-server settings.

## What it does

- A **Whitelist** tab on each Minecraft server: see, add and remove players.
- Add a player by name. The plugin looks up the account at Mojang and writes the UUID.
- Removing a player also kicks them if they are online.
- Turn the server's whitelist on or off (sends `whitelist on` / `whitelist off` to the console, so the server must be running) and see the current `white-list=` value from `server.properties`.
- Players can ask for access from the launcher. You approve, deny, or clear their request.
- Invite codes with a number of uses and an optional expiry.
- Players are proven with Mojang's session handshake. The player's access token never reaches the panel.

## Requirements

- Pelican Panel `1.0.0-rc.4` or later.
- A server whose egg has the tag `minecraft`. The tab is hidden on other servers.
- The server's files must be reachable through Wings. The plugin reads and writes `whitelist.json` and reads `server.properties` this way.
- For the launcher API: players with a Mojang/Microsoft account, and a panel that can reach `api.mojang.com` and `sessionserver.mojang.com`.

## Install

1. Download this repository as a zip.
2. In the admin area, open Plugins and import the zip file.
3. Install and enable **Whitelist Sync**.

To update, import the new zip the same way. Your settings, requests and codes are kept. Do not copy the files over the old folder by hand: Pelican stores the install state in `plugin.json`, and the copy would erase it.

Uninstalling deletes the plugin's settings, requests and codes. `whitelist.json` is not touched.

## Using the Whitelist tab

The tab shows the players in `whitelist.json`, the pending and denied requests, and the invite codes. Players added outside the panel (by hand or in-game) are listed too, marked "Added outside the panel".

Two subuser permissions, under **Whitelist**. Server owners and admins always have both.

| Permission | Allows |
|---|---|
| `whitelist.view` | Open the tab and see players and requests |
| `whitelist.manage` | Add and remove players, turn the whitelist on or off, approve, deny or clear requests, make and delete invite codes, change launcher settings |

The launcher settings and invite codes are shown to users with `whitelist.manage` only. Requests are visible with `whitelist.view`, but only `whitelist.manage` has the buttons.

**The API is off by default and is enabled per server.** In the tab, tick "Enable launcher API for this server" and save. The tab shows the base URL. You can also set a custom launcher ID (letters, digits, `_` and `-`, up to 40 characters, unique across servers). If it is empty, the server's short ID is used. While the API is off, every call returns `404`.

## API for launchers

Base path: `https://panel.example.com/whitelist/v1/{id}`, where `{id}` is the launcher ID or the short server ID, for example `a1b2c3d4`.

Send `Accept: application/json`. All answers are JSON.

### Flow

1. `POST /challenge` returns a random `serverId`.
2. The launcher calls Mojang itself: `POST https://sessionserver.mojang.com/session/minecraft/join` with the player's access token, profile UUID and that `serverId`. The token goes only to Mojang.
3. Within about 30 seconds, the launcher calls `status`, `request` or `redeem` with the player's `name` and the `serverId`. The panel asks Mojang `hasJoined` to confirm.
4. After the first success, the same `serverId` works for 5 minutes without another join. Then start again at step 1.

### Endpoints

| Method | Path | Body or query | Result |
|---|---|---|---|
| POST | `/challenge` | none | `{"serverId": "<40 hex>", "expires_in": 120}` |
| GET | `/status` | `name`, `serverId` | `{"status", "uuid", "name"}` |
| POST | `/request` | `name`, `serverId` | `{"status", "uuid", "name"}`. A new request returns `"status": "pending"`. |
| POST | `/redeem` | `name`, `serverId`, `code` | `{"status": "whitelisted", "uuid", "name"}` |

`status` is one of `whitelisted`, `pending`, `denied`, `none`. A denied player cannot ask again until you clear the request, but an invite code still works. Codes are 8 characters and not case-sensitive. A code is used only if the player is not already whitelisted.

### Example

```sh
curl -X POST -H "Accept: application/json" \
  https://panel.example.com/whitelist/v1/a1b2c3d4/challenge
# {"serverId":"3f9c0d...","expires_in":120}
```

### Errors

Panel errors use Pelican's format, for example `{"errors":[{"code":"HttpException","status":"401","detail":"..."}]}`. Some errors use a short form, `{"error": "..."}`.

| Status | Meaning |
|---|---|
| 401 | The `serverId` is unknown or expired, or Mojang did not confirm the join. Start again at `/challenge`. |
| 404 | Unknown server ID, or the launcher API is off. |
| 422 | `name` or `serverId` missing or malformed. Or `{"error": "invalid_code"}`: the code is wrong, used up or expired. |
| 429 | Too many calls. |
| 503 | `{"error": "server_unreachable"}`: the panel could not read or write the server's files, or `whitelist.json` is broken. Or `{"error": "mojang_unreachable"}`: Mojang is not answering. Try again later; the same `serverId` still works until it expires. |

### Limits and lifetimes

- Rate limit: 30 calls per minute per client IP, shared by all four calls.
- A challenge is valid for 120 seconds, and only until it is first verified.
- A verified `serverId` is valid for 300 seconds, for the same server and the same name only.

## Security notes

- A `serverId` only counts if this panel issued it for this server. Another site cannot replay a player's `/join`.
- If `whitelist.json` is not valid JSON, the plugin shows an error and refuses to change it. Fix the file first. A missing file is treated as an empty list.
- Changes to `whitelist.json` run under a per-server lock, then `whitelist reload` is sent. If the server is offline, it reads the new file on its next start.
- Invite code use is one atomic update, so the last use of a code cannot be taken twice. If writing the file fails, the use is given back.
- Only Mojang accounts can pass the handshake. Offline-mode or cracked accounts are not supported. Names must be 3 to 16 letters, digits or `_`.
- The rate limit uses the `CF-Connecting-IP` header when it is present, without checking it. This is only safe if the panel is reachable only through Cloudflare. Otherwise a client can set the header and avoid the limit.
- Removing a player in the tab removes the extra info for that player too.

## License

MIT

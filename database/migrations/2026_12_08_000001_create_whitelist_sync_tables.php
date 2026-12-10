<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-server launcher settings. A server with no row has the API off.
        Schema::create('ws_settings', function (Blueprint $t) {
            $t->unsignedInteger('server_id')->primary();
            $t->string('slug', 40)->nullable()->unique();
            $t->boolean('api_enabled')->default(false);
            $t->timestamps();
        });

        // Extra info only: whitelist.json stays the truth for who is whitelisted.
        // status: whitelisted (extra info for a file entry), pending (asked from the launcher), denied.
        Schema::create('ws_players', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('server_id');
            $t->string('uuid', 36);
            $t->string('name', 16);
            $t->string('status', 12);
            $t->unsignedInteger('added_by')->nullable();
            $t->string('note', 200)->nullable();
            $t->timestamps();
            $t->unique(['server_id', 'uuid']);
        });

        Schema::create('ws_codes', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('server_id');
            $t->string('code', 8)->unique();
            $t->unsignedInteger('uses_left');
            $t->timestamp('expires_at')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ws_codes');
        Schema::dropIfExists('ws_players');
        Schema::dropIfExists('ws_settings');
    }
};

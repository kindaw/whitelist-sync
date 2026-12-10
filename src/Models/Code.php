<?php

namespace Kindaw\WhitelistSync\Models;

use Illuminate\Database\Eloquent\Model;

class Code extends Model
{
    protected $table = 'ws_codes';

    protected $guarded = [];

    protected $casts = ['expires_at' => 'datetime'];
}

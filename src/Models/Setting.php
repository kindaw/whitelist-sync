<?php

namespace Kindaw\WhitelistSync\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'ws_settings';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['api_enabled' => 'boolean'];
}

<?php

namespace ESolution\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;

class TwoFALog extends Model
{
    protected $table;
    protected $fillable = [
        'user_id','event','ip','user_agent','meta'
    ];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('2fa.tables.logs', 'two_fa_logs');
    }
}

<?php

namespace ESolution\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;

class TwoFACode extends Model
{
    protected $table;
    protected $fillable = [
        'user_id','purpose','channel','destination','code_hash','code_plain','expires_at','attempts','max_attempts','ip','user_agent','used_at','locked_until'
    ];
    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
        'locked_until' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('2fa.tables.codes', 'two_fa_codes');
    }
}

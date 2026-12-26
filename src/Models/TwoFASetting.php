<?php

namespace ESolution\Laravel2FA\Models;

use Illuminate\Database\Eloquent\Model;

class TwoFASetting extends Model
{
    protected $table;
    protected $fillable = [
        'user_id','enabled','method','totp_secret','recovery_codes','locked_until','totp_last_counter','totp_pending_secret'
    ];
    protected $casts = [
        'enabled' => 'boolean',
        'locked_until' => 'datetime',
        'totp_secret' => 'encrypted',
        'totp_pending_secret' => 'encrypted',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('2fa.tables.settings', 'two_fa_settings');
    }
}

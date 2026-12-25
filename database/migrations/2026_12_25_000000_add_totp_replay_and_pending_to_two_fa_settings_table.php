<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('2fa.tables.settings', 'two_fa_settings'), function (Blueprint $table) {
            // last accepted TOTP time-step, so a code cannot be replayed
            $table->unsignedBigInteger('totp_last_counter')->nullable();
            // secret from init-totp, promoted to totp_secret only after confirm-totp
            $table->text('totp_pending_secret')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(config('2fa.tables.settings', 'two_fa_settings'), function (Blueprint $table) {
            $table->dropColumn(['totp_last_counter', 'totp_pending_secret']);
        });
    }
};

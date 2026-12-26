<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

// Encrypts TOTP secrets stored in plain text by versions before 2.1.0.
// Idempotent: values that already decrypt with the app key are left alone.
return new class extends Migration
{
    private array $columns = ['totp_secret', 'totp_pending_secret'];

    public function up(): void
    {
        $this->rewrap(function (string $value) {
            try {
                Crypt::decryptString($value);

                return null; // already encrypted
            } catch (DecryptException) {
                return Crypt::encryptString($value);
            }
        });
    }

    public function down(): void
    {
        $this->rewrap(function (string $value) {
            try {
                return Crypt::decryptString($value);
            } catch (DecryptException) {
                return null; // already plain text
            }
        });
    }

    private function rewrap(callable $convert): void
    {
        DB::table(config('2fa.tables.settings', 'two_fa_settings'))
            ->where(fn ($q) => $q->whereNotNull('totp_secret')->orWhereNotNull('totp_pending_secret'))
            ->chunkById(500, function ($rows) use ($convert) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach ($this->columns as $column) {
                        if ($row->$column !== null && ($new = $convert($row->$column)) !== null) {
                            $changes[$column] = $new;
                        }
                    }
                    if ($changes) {
                        DB::table(config('2fa.tables.settings', 'two_fa_settings'))->where('id', $row->id)->update($changes);
                    }
                }
            });
    }
};

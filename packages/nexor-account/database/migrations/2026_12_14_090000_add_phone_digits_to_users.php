<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Телефон для входа: только цифры, чтобы «+7 (900) 000-00-00» и «89000000000»
 * находили один аккаунт. Само поле `phone` остаётся таким, как его ввели.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'phone_digits')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone_digits', 20)->nullable()->index()->after('phone');
        });

        // Уже заведённым пользователям — сразу, иначе по старым телефонам не войти.
        if (Schema::hasColumn('users', 'phone')) {
            DB::table('users')->whereNotNull('phone')->orderBy('id')->each(function (object $user): void {
                $digits = preg_replace('/\D+/', '', (string) $user->phone) ?? '';

                if (strlen($digits) === 11 && $digits[0] === '8') {
                    $digits = '7'.substr($digits, 1);
                }

                DB::table('users')->where('id', $user->id)->update(['phone_digits' => $digits === '' ? null : $digits]);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'phone_digits')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex(['phone_digits']);
                $table->dropColumn('phone_digits');
            });
        }
    }
};

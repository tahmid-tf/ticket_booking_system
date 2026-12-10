<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Encrypts event signing keys, organizer tax numbers and raw gateway payloads
 * at rest with APP_KEY. Columns become text (ciphertext is longer and is not
 * valid JSON) and existing rows are encrypted in place.
 */
return new class extends Migration
{
    /**
     * @var array<string, list<string>>
     */
    private const COLUMNS = [
        'events' => ['ticket_secret'],
        'organizations' => ['trade_licence', 'tin', 'bin'],
        'payments' => ['payload'],
        'payment_webhooks' => ['payload'],
        'refunds' => ['payload'],
    ];

    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->text('ticket_secret')->comment('Per-event HMAC key for offline ticket verification (encrypted)')->change());

        Schema::table('organizations', function (Blueprint $table) {
            $table->text('trade_licence')->nullable()->change();
            $table->text('tin')->nullable()->change();
            $table->text('bin')->nullable()->change();
        });

        Schema::table('payments', fn (Blueprint $table) => $table->longText('payload')->nullable()->comment('Raw verified gateway response (encrypted)')->change());
        Schema::table('payment_webhooks', fn (Blueprint $table) => $table->longText('payload')->change());
        Schema::table('refunds', fn (Blueprint $table) => $table->longText('payload')->nullable()->change());

        $this->transform(fn (string $value) => $this->isEncrypted($value) ? $value : Crypt::encryptString($value));
    }

    public function down(): void
    {
        $this->transform(fn (string $value) => $this->isEncrypted($value) ? Crypt::decryptString($value) : $value);

        Schema::table('events', fn (Blueprint $table) => $table->string('ticket_secret', 64)->comment('Per-event HMAC key for offline ticket verification')->change());

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('trade_licence')->nullable()->change();
            $table->string('tin')->nullable()->change();
            $table->string('bin')->nullable()->change();
        });

        Schema::table('payments', fn (Blueprint $table) => $table->json('payload')->nullable()->comment('Raw verified gateway response')->change());
        Schema::table('payment_webhooks', fn (Blueprint $table) => $table->json('payload')->change());
        Schema::table('refunds', fn (Blueprint $table) => $table->json('payload')->nullable()->change());
    }

    /**
     * Apply the callback to every non-empty value, a chunk at a time.
     *
     * @param  Closure(string): string  $callback
     */
    private function transform(Closure $callback): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            DB::table($table)->select(['id', ...$columns])->orderBy('id')->chunkById(500, function ($rows) use ($table, $columns, $callback) {
                foreach ($rows as $row) {
                    $changes = [];

                    foreach ($columns as $column) {
                        if ($row->{$column} !== null && $row->{$column} !== '') {
                            $changes[$column] = $callback($row->{$column});
                        }
                    }

                    if ($changes !== []) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            });
        }
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};

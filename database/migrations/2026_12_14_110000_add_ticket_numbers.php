<?php

use App\Support\Tickets\TicketNumbers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('ticket_prefix', 12)->nullable()->unique()->comment('Starts every ticket number, e.g. DN; fixed once the first ticket is issued');
            $table->unsignedInteger('last_ticket_number')->default(0);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->string('number', 24)->nullable()->unique()->after('short_code')->comment('Shown to people, e.g. DN-01');
        });

        DB::table('tickets')->orderBy('id')->select(['id', 'event_id'])->each(function (object $ticket) {
            DB::table('tickets')->where('id', $ticket->id)->update(['number' => TicketNumbers::next($ticket->event_id)]);
        });
    }

    public function down(): void
    {
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn('number'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['ticket_prefix', 'last_ticket_number']));
    }
};

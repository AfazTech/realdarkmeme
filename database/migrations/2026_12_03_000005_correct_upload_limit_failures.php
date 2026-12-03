<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        // The previous guard threw locally, before creating the Telegram client.
        DB::table('publications')->where('status','uncertain')
            ->whereNull('telegram_message_id')
            ->where('error','Video exceeds standard Telegram Bot API upload limit.')
            ->update(['status'=>'failed','updated_at'=>now()]);
    }
    public function down(): void {
        // Correcting a known pre-upload failure is not reversible safely.
    }
};

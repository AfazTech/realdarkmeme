<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('bot_admins',function(Blueprint $t){
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('telegram_user_id')->unique();
            $t->boolean('notifications')->default(true);
            $t->unsignedBigInteger('event_cursor')->default(0);
            $t->timestamps();
        });
        Schema::create('bot_pairings',function(Blueprint $t){
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->string('digest',64)->unique();
            $t->string('generation',64);
            $t->timestamp('expires_at');
            $t->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('bot_pairings');
        Schema::dropIfExists('bot_admins');
    }
};

<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('bot_admins',function(Blueprint $t){
            $t->text('library_preferences')->nullable();
            $t->text('notification_preferences')->nullable();
        });
    }
    public function down(): void {
        Schema::table('bot_admins',fn(Blueprint $t)=>$t->dropColumn(['library_preferences','notification_preferences']));
    }
};

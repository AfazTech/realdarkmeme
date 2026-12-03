<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('channels', function(Blueprint $t) {
            $t->string('access_status',24)->default('unchecked');
            $t->timestamp('access_checked_at')->nullable();
        });
    }
    public function down(): void {
        Schema::table('channels', fn(Blueprint $t) => $t->dropColumn(['access_status','access_checked_at']));
    }
};

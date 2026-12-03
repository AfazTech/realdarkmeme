<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('channels',fn(Blueprint $t)=>$t->timestamp('removed_at')->nullable()->index());
    }
    public function down(): void {
        Schema::table('channels',fn(Blueprint $t)=>$t->dropIndex(['removed_at']));
        Schema::table('channels',fn(Blueprint $t)=>$t->dropColumn('removed_at'));
    }
};

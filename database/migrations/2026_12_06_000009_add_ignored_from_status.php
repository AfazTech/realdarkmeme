<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('videos',fn(Blueprint $t)=>$t->string('ignored_from_status',32)->nullable());
    }
    public function down(): void {
        if(\Illuminate\Support\Facades\DB::table('videos')->where('status','ignored')->exists())
            throw new \RuntimeException('Restore ignored videos before rolling back.');
        Schema::table('videos',fn(Blueprint $t)=>$t->dropColumn('ignored_from_status'));
    }
};

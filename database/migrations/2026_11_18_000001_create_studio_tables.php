<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username',40)->unique();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('channels', function (Blueprint $t) {
            $t->id();
            $t->string('peer_id',80)->unique();
            $t->string('identifier')->nullable();
            $t->string('label',120);
            $t->boolean('enabled')->default(true)->index();
            $t->timestamps();
        });
        Schema::create('videos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained('channels')->restrictOnDelete();
            $t->unsignedBigInteger('telegram_message_id');
            $t->string('source_path')->nullable();
            $t->unsignedBigInteger('source_size')->default(0);
            $t->timestamp('source_date')->nullable();
            $t->string('first_frame_path')->nullable();
            $t->text('ocr_text')->nullable();
            $t->text('title')->nullable();
            $t->text('caption_body')->nullable();
            $t->text('caption')->nullable();
            $t->json('overrides')->nullable();
            $t->string('status',32)->default('queued')->index();
            $t->unsignedTinyInteger('progress')->default(0);
            $t->text('error')->nullable();
            $t->unsignedBigInteger('current_render_id')->nullable()->index();
            $t->timestamps();
            $t->unique(['channel_id','telegram_message_id']);
        });
        Schema::create('renders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('video_id')->constrained('videos')->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('status',32)->default('queued')->index();
            $t->string('output_path')->nullable();
            $t->string('poster_path')->nullable();
            $t->text('title')->nullable();
            $t->text('caption')->nullable();
            $t->json('settings_snapshot')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['video_id','version']);
        });
        Schema::table('videos', function (Blueprint $t) {
            $t->foreign('current_render_id')->references('id')->on('renders')->nullOnDelete();
        });
        Schema::create('publications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('video_id')->constrained('videos')->cascadeOnDelete();
            $t->foreignId('render_id')->unique()->constrained('renders')->cascadeOnDelete();
            $t->string('destination',120);
            $t->string('status',32)->default('queued')->index();
            $t->bigInteger('telegram_message_id')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value');
            $t->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->string('event')->index();
            $t->text('detail');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->unique();
            $t->text('connection');
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('publications');
        Schema::table('videos', fn(Blueprint $t) => $t->dropForeign(['current_render_id']));
        Schema::dropIfExists('renders');
        Schema::dropIfExists('videos');
        Schema::dropIfExists('channels');
        Schema::dropIfExists('users');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable()->after('deleted_by');
            $table->boolean('removed_by_admin')->default(false)->after('hidden_at');
        });

        Schema::create('moderation_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 32);
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_log');

        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn(['hidden_at', 'removed_by_admin']);
        });
    }
};

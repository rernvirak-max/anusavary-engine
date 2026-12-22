<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->string('visibility', 16)->default('private');
            $table->string('original_name');
            $table->string('disk');
            $table->string('original_path');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('sha256', 64);
            $table->date('taken_start')->nullable();
            $table->date('taken_end')->nullable();
            $table->string('date_precision', 16)->default('unknown');
            $table->string('date_label')->nullable();
            $table->string('date_source', 16)->default('none');
            $table->string('caption')->nullable();
            $table->text('story')->nullable();
            $table->unsignedBigInteger('place_id')->nullable();
            $table->string('thumb_path')->nullable();
            $table->string('web_path')->nullable();
            $table->string('processing_status', 32)->default('pending');
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['owner_id', 'sha256']);
            $table->index(['owner_id', 'visibility']);
            $table->index('visibility');
        });

        Schema::create('photo_user', function (Blueprint $table) {
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shared_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['photo_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_user');
        Schema::dropIfExists('photos');
    }
};

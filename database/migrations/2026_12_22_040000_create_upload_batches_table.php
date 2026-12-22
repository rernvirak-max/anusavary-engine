<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upload_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('defaults')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->timestamps();
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->foreignId('upload_batch_id')->nullable()->after('uploaded_by')->constrained('upload_batches')->nullOnDelete();
            $table->json('import_defaults')->nullable()->after('processing_status');
            $table->text('processing_error')->nullable()->after('import_defaults');
            $table->index('taken_start');
            $table->index('processing_status');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('upload_batch_id');
            $table->dropColumn(['import_defaults', 'processing_error']);
            $table->dropIndex(['taken_start']);
            $table->dropIndex(['processing_status']);
        });

        Schema::dropIfExists('upload_batches');
    }
};

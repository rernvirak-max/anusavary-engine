<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->boolean('date_approximate')->default(false)->after('date_precision');
            $table->foreignId('caption_edited_by')->nullable()->after('story')->constrained('users')->nullOnDelete();
            $table->timestamp('caption_edited_at')->nullable()->after('caption_edited_by');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('caption_edited_by');
            $table->dropColumn(['date_approximate', 'caption_edited_at']);
        });
    }
};

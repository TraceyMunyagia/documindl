<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // The default Documents list: one business, newest first.
            $table->index(['business_id', 'created_at']);
            // The uploader filter, and the employee view of the review queue.
            $table->index(['business_id', 'uploaded_by']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'uploaded_by']);
            $table->dropIndex(['business_id', 'created_at']);
        });
    }
};

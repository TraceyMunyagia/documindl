<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // e.g. {"email_tasks": true, "email_reminders": false}; missing keys mean "on".
            $table->jsonb('notification_preferences')->nullable();
        });

        // One row per reminder sent. The unique key stops the same reminder going out twice.
        Schema::create('sent_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->morphs('remindable');
            $table->string('reminder', 40);
            $table->timestamp('created_at')->nullable();

            $table->unique(['remindable_type', 'remindable_id', 'reminder']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_reminders');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });
    }
};

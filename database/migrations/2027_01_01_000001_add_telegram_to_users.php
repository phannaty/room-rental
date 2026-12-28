<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admins get their login codes here.
        Schema::table('users', function (Blueprint $table) {
            $table->string('telegram_chat_id', 40)->nullable();
            $table->string('telegram_code', 40)->nullable()->unique();
            $table->timestamp('telegram_code_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['telegram_code']);
            $table->dropColumn(['telegram_chat_id', 'telegram_code', 'telegram_code_expires_at']);
        });
    }
};

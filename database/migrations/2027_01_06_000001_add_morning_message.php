<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each person can turn it off on the profile page.
        Schema::table('users', fn (Blueprint $table) => $table->boolean('morning_message')->default(true));

        // The last day it was sent, so nobody gets it twice.
        Schema::table('account_users', fn (Blueprint $table) => $table->date('morning_sent_on')->nullable());
    }

    public function down(): void
    {
        Schema::table('account_users', fn (Blueprint $table) => $table->dropColumn('morning_sent_on'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('morning_message'));
    }
};

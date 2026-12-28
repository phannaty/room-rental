<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 60);
            $table->unsignedInteger('room_limit')->nullable(); // null means no limit
            $table->timestamps();
        });

        // Registration needs the free plan, so it is created with the table.
        DB::table('plans')->insert([
            ['code' => 'free', 'name' => 'Free', 'room_limit' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'standard', 'name' => 'Standard', 'room_limit' => 50, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('phone', 20)->nullable();
            $table->string('invoice_currency', 3)->default('USD');
            $table->string('language', 2)->default('km');
            $table->string('status', 20)->default('active'); // active or suspended
            $table->timestamps();
        });

        Schema::create('account_users', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['account_id', 'user_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 60);
            $table->string('record_type', 60);
            $table->unsignedBigInteger('record_id');
            $table->string('label');
            $table->json('before');
            $table->json('after');
            $table->timestamp('created_at')->nullable();
            $table->index(['account_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('account_users');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('plans');
    }
};

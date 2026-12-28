<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links between business tables use the pair (account_id, id). The database
 * itself then refuses a room that points to another landlord's building.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('address')->nullable();
            $table->unsignedTinyInteger('billing_day')->default(1);
            $table->unsignedTinyInteger('due_days')->default(5);
            $table->timestamps();
            $table->unique(['account_id', 'id']);
        });

        Schema::create('building_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('building_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
            $table->unique(['building_id', 'user_id']);
            $table->foreign(['account_id', 'building_id'])->references(['account_id', 'id'])->on('buildings')->cascadeOnDelete();
            $table->foreign(['account_id', 'user_id'])->references(['account_id', 'user_id'])->on('account_users')->cascadeOnDelete();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('building_id');
            $table->string('number', 20);
            $table->smallInteger('floor')->nullable();
            $table->unsignedBigInteger('default_rent'); // riel, or US cents
            $table->string('currency', 3);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['account_id', 'id']);
            $table->unique(['building_id', 'number']);
            $table->foreign(['account_id', 'building_id'])->references(['account_id', 'id'])->on('buildings')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('building_users');
        Schema::dropIfExists('buildings');
    }
};

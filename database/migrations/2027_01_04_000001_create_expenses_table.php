<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('building_id')->nullable()->index(); // empty means the whole business
            $table->string('type', 20);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->unsignedInteger('exchange_rate'); // a copy, so old months keep their numbers
            $table->unsignedBigInteger('value'); // in 1/100 riel at that rate, like payments
            $table->date('paid_on');
            $table->string('note')->nullable();
            $table->string('receipt_path')->nullable(); // a private file
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'id']);
            $table->index(['account_id', 'paid_on']);
            $table->foreign(['account_id', 'building_id'])->references(['account_id', 'id'])->on('buildings')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};

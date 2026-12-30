<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advance_entries', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('lease_id')->index();
            $table->unsignedBigInteger('payment_id')->nullable()->unique(); // the payment this money was used for
            $table->string('type', 20);
            $table->string('method', 20)->nullable(); // how the renter paid it: cash or khqr
            $table->unsignedBigInteger('amount'); // always positive; the type gives the direction
            $table->string('currency', 3);
            $table->unsignedInteger('exchange_rate'); // a copy, so old months keep their numbers
            $table->unsignedBigInteger('value'); // in 1/100 riel at that rate, like payments
            $table->date('happened_on');
            $table->string('reference', 60)->nullable(); // the bank's transaction number
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'id']);
            $table->index(['account_id', 'happened_on']);
            $table->index(['account_id', 'reference']);
            $table->foreign(['account_id', 'lease_id'])->references(['account_id', 'id'])->on('leases')->restrictOnDelete();
            $table->foreign(['account_id', 'payment_id'])->references(['account_id', 'id'])->on('payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_entries');
    }
};

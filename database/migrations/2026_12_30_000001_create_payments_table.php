<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The landlord's own KHQR pictures, one for each currency. Private files.
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('khqr_usd_path')->nullable();
            $table->string('khqr_khr_path')->nullable();
        });

        // A one-time code that joins a renter to their Telegram chat.
        Schema::table('renters', function (Blueprint $table) {
            $table->string('telegram_code', 40)->nullable()->unique();
            $table->timestamp('telegram_code_expires_at')->nullable();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id')->index();
            $table->unsignedBigInteger('deposit_entry_id')->nullable()->index();
            $table->string('method', 20);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->unsignedBigInteger('value'); // in 1/100 riel at the invoice's rate, so currencies can be added up exactly
            $table->date('paid_on');
            $table->string('reference', 60)->nullable(); // the bank's transaction number
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'id']);
            $table->index(['account_id', 'reference']);
            $table->foreign(['account_id', 'invoice_id'])->references(['account_id', 'id'])->on('invoices')->restrictOnDelete();
            $table->foreign(['account_id', 'deposit_entry_id'])->references(['account_id', 'id'])->on('deposit_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('renters', function (Blueprint $table) {
            $table->dropUnique(['telegram_code']);
            $table->dropColumn(['telegram_code', 'telegram_code_expires_at']);
        });
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn(['khqr_usd_path', 'khqr_khr_path']));
    }
};

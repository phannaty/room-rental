<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Off until the owner turns it on, so no renter gets a surprise message.
        Schema::table('accounts', fn (Blueprint $table) => $table->boolean('reminders')->default(false));

        Schema::create('invoice_reminders', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id');
            $table->string('kind', 20); // before, late or last
            $table->timestamp('sent_at')->nullable(); // empty when sending failed
            $table->timestamps();
            $table->unique(['account_id', 'id']);
            $table->unique(['invoice_id', 'kind']); // never the same reminder twice
            $table->foreign(['account_id', 'invoice_id'])->references(['account_id', 'id'])->on('invoices')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_reminders');
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('reminders'));
    }
};

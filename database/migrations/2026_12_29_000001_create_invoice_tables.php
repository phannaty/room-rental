<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->unsignedInteger('exchange_rate')->nullable(); // riel for one US dollar
        });

        // The landlord's own price per kWh and per cubic metre. Empty means it is not billed by meter.
        Schema::table('buildings', function (Blueprint $table) {
            $table->unsignedBigInteger('electricity_price')->nullable();
            $table->string('electricity_currency', 3)->default('KHR');
            $table->unsignedBigInteger('water_price')->nullable();
            $table->string('water_currency', 3)->default('KHR');
        });

        Schema::table('leases', function (Blueprint $table) {
            $table->unsignedSmallInteger('vehicles')->default(0);
            $table->date('bills_from')->nullable(); // set when the lease starts; empty means it never started
        });
        DB::table('leases')
            ->whereExists(fn ($query) => $query->from('lease_rents')->whereColumn('lease_rents.lease_id', 'leases.id'))
            ->update(['bills_from' => DB::raw('starts_on')]);

        Schema::create('meter_readings', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'lease_id', 'leases');
            $table->string('type', 20);
            $table->unsignedInteger('value'); // whole kWh or cubic metres
            $table->date('read_on');
            $table->boolean('is_start')->default(false); // move-in, or a new meter: nothing is counted before it
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $this->voidable($table);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'lease_id', 'leases');
            $table->unsignedInteger('number');
            $table->string('renter_name', 100); // as they were on the day
            $table->string('room_title', 130);
            $table->date('period_from');
            $table->date('period_to');
            $table->date('issued_on');
            $table->date('due_on');
            $table->unsignedInteger('exchange_rate');
            // Lines keep their own currency. The totals show the whole invoice in each currency.
            $table->unsignedBigInteger('subtotal_usd');
            $table->unsignedBigInteger('subtotal_khr');
            $table->unsignedBigInteger('total_usd');
            $table->unsignedBigInteger('total_khr');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $this->voidable($table);
            $table->unique(['account_id', 'number']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'invoice_id', 'invoices');
            $this->link($table, 'meter_reading_id', 'meter_readings', nullable: true);
            $table->string('type', 20);
            $table->string('name', 60)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedSmallInteger('days')->nullable(); // only for part of a month
            $table->unsignedSmallInteger('days_in_month')->nullable();
            $table->unsignedInteger('meter_from')->nullable();
            $table->unsignedInteger('meter_to')->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
        });

        DB::statement('CREATE UNIQUE INDEX invoices_one_per_period ON invoices (lease_id, period_from) WHERE voided_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('meter_readings');
        Schema::table('leases', fn (Blueprint $table) => $table->dropColumn(['vehicles', 'bills_from']));
        Schema::table('buildings', fn (Blueprint $table) => $table->dropColumn(['electricity_price', 'electricity_currency', 'water_price', 'water_currency']));
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('exchange_rate'));
    }

    private function base(Blueprint $table): void
    {
        $table->id();
        $table->ulid()->unique();
        $table->foreignId('account_id')->constrained()->restrictOnDelete();
        $table->timestamps();
        $table->unique(['account_id', 'id']);
    }

    private function link(Blueprint $table, string $column, string $to, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable)->index();
        $table->foreign(['account_id', $column])->references(['account_id', 'id'])->on($to)->restrictOnDelete();
    }

    private function voidable(Blueprint $table): void
    {
        $table->timestamp('voided_at')->nullable();
        $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->string('void_reason')->nullable();
    }
};

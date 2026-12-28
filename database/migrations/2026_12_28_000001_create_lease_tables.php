<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Calendar dates are plain dates in Phnom Penh time. Timestamps are UTC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('renters', function (Blueprint $table) {
            $this->base($table);
            $table->string('name', 100);
            $table->string('phone', 20)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->string('id_type', 20)->nullable();
            $table->text('id_number')->nullable(); // encrypted
            $table->string('telegram_chat_id', 40)->nullable();
            $table->index(['account_id', 'name']);
        });

        Schema::create('leases', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'room_id', 'rooms');
            $this->link($table, 'main_renter_id', 'renters');
            $table->date('starts_on');
            $table->date('ends_on')->nullable(); // what was agreed
            $table->date('ended_on')->nullable(); // what really happened
            $table->unsignedBigInteger('rent'); // the first rent; later changes are in lease_rents
            $table->string('currency', 3);
            $table->string('status', 20)->default('draft');
            $table->boolean('is_special')->default(false);
            $table->date('certified_on')->nullable();
            $table->date('rent_locked_until')->nullable();
            $table->index(['room_id', 'status']);
        });

        Schema::create('lease_occupants', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'lease_id', 'leases');
            $this->link($table, 'renter_id', 'renters');
            $table->date('moved_in');
            $table->date('moved_out')->nullable();
            $table->date('reported_on')->nullable();
        });

        Schema::create('lease_rents', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'lease_id', 'leases');
            $table->unsignedBigInteger('amount'); // in the lease's currency
            $table->date('starts_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $this->voidable($table);
        });

        Schema::create('lease_charges', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'lease_id', 'leases');
            $table->string('name', 60);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('basis', 20);
            $table->date('starts_on');
            $table->date('stopped_on')->nullable();
        });

        Schema::create('deposit_entries', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'lease_id', 'leases');
            $table->string('type', 20);
            $table->unsignedBigInteger('amount'); // always positive; the type gives the direction
            $table->string('currency', 3);
            $table->date('happened_on');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $this->voidable($table);
        });

        // Two real links rather than owner_type + owner_id, so the database can
        // refuse a file that points to another landlord's renter.
        Schema::create('documents', function (Blueprint $table) {
            $this->base($table);
            $this->link($table, 'renter_id', 'renters', nullable: true);
            $this->link($table, 'lease_id', 'leases', nullable: true);
            $table->string('kind', 20);
            $table->string('private_path');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        // These hold even when two staff save at the same moment. SQLite and PostgreSQL only.
        DB::statement("CREATE UNIQUE INDEX leases_one_active_per_room ON leases (room_id) WHERE status = 'active'");
        DB::statement('CREATE UNIQUE INDEX lease_occupants_once ON lease_occupants (lease_id, renter_id) WHERE moved_out IS NULL');
        DB::statement('CREATE UNIQUE INDEX lease_rents_one_per_day ON lease_rents (lease_id, starts_on) WHERE voided_at IS NULL');
    }

    public function down(): void
    {
        foreach (['documents', 'deposit_entries', 'lease_charges', 'lease_rents', 'lease_occupants', 'leases', 'renters'] as $table) {
            Schema::dropIfExists($table);
        }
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

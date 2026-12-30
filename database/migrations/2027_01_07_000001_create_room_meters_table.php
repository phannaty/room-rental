<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rooms that differ from their building. No row means the room pays the landlord the building's price.
        Schema::create('room_meters', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('room_id')->index();
            $table->string('type', 20);
            $table->boolean('is_billed'); // no: the renter pays EDC or the water company directly
            $table->date('starts_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['account_id', 'id']);
            $table->foreign(['account_id', 'room_id'])->references(['account_id', 'id'])->on('rooms')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_meters');
    }
};

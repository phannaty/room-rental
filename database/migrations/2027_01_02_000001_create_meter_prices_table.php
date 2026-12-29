<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TYPES = ['electricity', 'water'];

    public function up(): void
    {
        // Every price a building has had, so a month that is billed late keeps its own price.
        Schema::create('meter_prices', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('building_id')->index();
            $table->string('type', 20);
            $table->unsignedBigInteger('amount')->nullable(); // empty means it is not billed by meter
            $table->string('currency', 3);
            $table->date('starts_on')->nullable(); // empty means from the beginning
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['account_id', 'id']);
            // Only a building without rooms can be deleted, so its prices were never used.
            $table->foreign(['account_id', 'building_id'])->references(['account_id', 'id'])->on('buildings')->cascadeOnDelete();
        });

        foreach (DB::table('buildings')->orderBy('id')->get() as $building) {
            foreach (self::TYPES as $type) {
                if ($building->{$type.'_price'} !== null) {
                    DB::table('meter_prices')->insert([
                        'ulid' => strtolower((string) Str::ulid()),
                        'account_id' => $building->account_id,
                        'building_id' => $building->id,
                        'type' => $type,
                        'amount' => $building->{$type.'_price'},
                        'currency' => $building->{$type.'_currency'},
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        Schema::table('buildings', fn (Blueprint $table) => $table->dropColumn(['electricity_price', 'electricity_currency', 'water_price', 'water_currency']));
    }

    public function down(): void
    {
        Schema::table('buildings', function (Blueprint $table) {
            foreach (self::TYPES as $type) {
                $table->unsignedBigInteger($type.'_price')->nullable();
                $table->string($type.'_currency', 3)->default('KHR');
            }
        });
        foreach (DB::table('meter_prices')->orderBy('id')->get() as $price) {
            DB::table('buildings')->where('id', $price->building_id)->update([$price->type.'_price' => $price->amount, $price->type.'_currency' => $price->currency]);
        }
        Schema::dropIfExists('meter_prices');
    }
};

<?php

use App\Models\Account;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The last day without a room limit, in Phnom Penh time.
        Schema::table('accounts', fn (Blueprint $table) => $table->date('free_until')->nullable());

        // The offer is for everybody, so businesses that already exist get it from today.
        DB::table('accounts')->update(['free_until' => Account::freeMonthsEnd()]);
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('free_until'));
    }
};

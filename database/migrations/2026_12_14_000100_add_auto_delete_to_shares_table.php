<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shares', function (Blueprint $table) {
            $table->boolean('keep')->default(false)->after('burn_after_read');
            $table->timestamp('exhausted_at')->nullable()->after('max_downloads');
        });

        // Shares already at their limit get the full grace period from today.
        DB::table('shares')
            ->whereNotNull('max_downloads')
            ->whereColumn('downloads', '>=', 'max_downloads')
            ->update(['exhausted_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('shares', function (Blueprint $table) {
            $table->dropColumn(['keep', 'exhausted_at']);
        });
    }
};

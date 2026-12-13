<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shares', function (Blueprint $table) {
            $table->string('type', 16)->default('text')->after('slug');
            $table->longText('content')->nullable()->change();
            $table->string('file_path')->nullable()->after('language');
            $table->string('file_name')->nullable()->after('file_path');
            $table->string('file_mime', 127)->nullable()->after('file_name');
            $table->unsignedBigInteger('file_size')->nullable()->after('file_mime');
            $table->unsignedInteger('downloads')->default(0)->after('views');
            $table->unsignedInteger('max_downloads')->nullable()->after('downloads');
        });
    }

    /** File and photo shares cannot exist in the old schema, so rolling back removes them. */
    public function down(): void
    {
        DB::table('shares')->where('type', '!=', 'text')->delete();
        Storage::disk('local')->deleteDirectory('shares');

        Schema::table('shares', function (Blueprint $table) {
            $table->dropColumn(['type', 'file_path', 'file_name', 'file_mime', 'file_size', 'downloads', 'max_downloads']);
            $table->longText('content')->nullable(false)->change();
        });
    }
};

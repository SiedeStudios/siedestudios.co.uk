<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playtest_signups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('email', 120)->unique();
            $table->string('discord', 40);
            $table->string('terms_version', 20);
            $table->timestamp('terms_accepted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('playtest_signups');
    }
};

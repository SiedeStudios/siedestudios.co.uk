<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug', 24)->unique();
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('password')->nullable();
            $table->unsignedSmallInteger('max_files')->default(10);
            $table->unsignedInteger('max_total_mb')->default(1024);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('file_request_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_request_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('path');
            $table->string('mime', 127);
            $table->unsignedBigInteger('size');
            $table->string('uploader_name', 80)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_request_uploads');
        Schema::dropIfExists('file_requests');
        Storage::disk('local')->deleteDirectory('file-requests');
    }
};

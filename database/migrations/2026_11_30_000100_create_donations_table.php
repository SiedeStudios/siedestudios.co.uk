<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->string('display_name', 40)->nullable();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('GBP');
            $table->string('status', 16)->default('pending');
            $table->string('paypal_txn_id')->nullable()->unique();
            $table->decimal('paid_amount', 10, 2)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'paid_at']);
        });

        Schema::table('ipn_logs', function (Blueprint $table) {
            $table->foreignId('donation_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ipn_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('donation_id');
        });

        Schema::dropIfExists('donations');
    }
};

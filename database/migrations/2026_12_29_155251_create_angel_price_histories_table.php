<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('angel_price_histories', function (Blueprint $table) {
            $table->foreignId('stock_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('symbol', 30);
            $table->string('series', 10);
            $table->string('instrument', 24)->nullable();
            $table->string('status', 16)->index();
            $table->dateTime('requested_at')->index();
            $table->boolean('auto_update')->default(false);
            $table->date('from_date');
            $table->date('to_date');
            $table->date('next_end');
            $table->date('first_date')->nullable();
            $table->date('last_date')->nullable();
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedTinyInteger('retries')->default(0);
            $table->dateTime('retry_at')->nullable();
            $table->string('error')->nullable();
            $table->longText('bars')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('angel_price_histories');
    }
};

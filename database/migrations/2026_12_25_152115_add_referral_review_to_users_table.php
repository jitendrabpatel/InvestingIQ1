<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('referral_status', 16)->nullable()->index();
            $table->text('referral_name')->nullable();
            $table->text('referral_phone')->nullable();
            $table->foreignId('referral_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('referral_reviewed_at')->nullable();
            $table->timestamp('referral_released_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referral_reviewed_by');
            $table->dropIndex(['referral_status']);
            $table->dropColumn(['referral_status', 'referral_name', 'referral_phone', 'referral_reviewed_at', 'referral_released_at']);
        });
    }
};

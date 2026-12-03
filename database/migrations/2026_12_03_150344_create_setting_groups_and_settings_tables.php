<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-editable settings that replace .env values (see config/settings.php): one row per group
 * (Email, AI services, ...) and one row per saved value. Secrets are stored encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setting_groups', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setting_group_id')->constrained('setting_groups')->cascadeOnDelete();
            $table->string('key', 80);
            $table->text('value')->nullable();
            $table->boolean('is_secret')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['setting_group_id', 'key']);
        });

        $this->moveSupportAddresses();
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('setting_groups');
    }

    /**
     * The complaint addresses saved earlier in Admin > Support Desk move into the new table.
     */
    private function moveSupportAddresses(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }
        $stored = DB::table('app_settings')->where('key', 'support.notification_emails')->value('value');
        $emails = is_string($stored) ? json_decode($stored, true) : null;
        if (! is_array($emails) || $emails === []) {
            return;
        }

        $groupId = DB::table('setting_groups')->insertGetId([
            'key' => 'support', 'name' => 'Customer support', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('settings')->insert([
            'setting_group_id' => $groupId, 'key' => 'notification_emails', 'value' => implode(', ', $emails),
            'is_secret' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('app_settings')->where('key', 'support.notification_emails')->delete();
    }
};

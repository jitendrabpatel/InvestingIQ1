<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdminPaymentExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_transaction_export_streams_rows_with_user_details_in_newest_first_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $firstUser = User::factory()->create(['name' => 'First Payer', 'email' => 'first@example.test']);
        $secondUser = User::factory()->create(['name' => 'Second Payer', 'email' => 'second@example.test']);

        Payment::create([
            'user_id' => $firstUser->id,
            'gateway' => 'MANUAL',
            'gateway_payment_id' => 'PAY-OLDER',
            'plan_tier' => 'STARTER',
            'billing_cycle' => 'MONTHLY',
            'amount' => 199,
            'payment_method' => 'UPI',
            'status' => 'SUCCESS',
            'created_at' => now()->subDay(),
        ]);
        Payment::create([
            'user_id' => $secondUser->id,
            'gateway' => 'MANUAL',
            'gateway_payment_id' => 'PAY-NEWER',
            'plan_tier' => 'ELITE',
            'billing_cycle' => 'ANNUAL',
            'amount' => 1799,
            'payment_method' => 'CARD',
            'status' => 'SUCCESS',
            'created_at' => now(),
        ]);

        $csv = $this->actingAs($admin)
            ->get(route('admin.export-transactions'))
            ->assertOk()
            ->streamedContent();

        $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", $csv), static fn (string $row): bool => trim($row) !== '')));

        $this->assertSame(['Txn ID', 'User Name', 'Email', 'Plan Tier', 'Billing Cycle', 'Amount (INR)', 'Method', 'Status', 'Date'], $rows[0]);
        $this->assertSame(['PAY-NEWER', 'Second Payer', 'second@example.test', 'ELITE', 'ANNUAL', '1799', 'CARD', 'SUCCESS'], array_slice($rows[1], 0, 8));
        $this->assertSame(['PAY-OLDER', 'First Payer', 'first@example.test', 'STARTER', 'MONTHLY', '199', 'UPI', 'SUCCESS'], array_slice($rows[2], 0, 8));
    }
}

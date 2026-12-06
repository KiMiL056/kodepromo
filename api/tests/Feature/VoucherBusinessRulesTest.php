<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Merchant;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoucherBusinessRulesTest extends TestCase
{
    use RefreshDatabase;

    private function createMerchantWithCampaign(array $campaignOverrides = []): array
    {
        $merchant = Merchant::create([
            'name' => 'Toko Uji KodePromo',
            'api_key' => 'kp_test_' . Str::random(24),
            'is_active' => true,
        ]);

        $campaign = Campaign::create(array_merge([
            'merchant_id' => $merchant->id,
            'name' => 'Kampanye Flash Sale',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(7),
            'is_active' => true,
        ], $campaignOverrides));

        return [$merchant, $campaign];
    }

    public function test_health_endpoint_returns_ok_and_database_status(): void
    {
        $response = $this->getJson('/health');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'database' => 'connected',
            ]);
    }

    public function test_percentage_discount_is_capped_by_max_discount_and_meets_min_order(): void
    {
        [$merchant, $campaign] = $this->createMerchantWithCampaign();

        Voucher::create([
            'campaign_id' => $campaign->id,
            'code' => 'HEMAT50',
            'discount_type' => 'percentage',
            'discount_value' => 50,
            'max_discount' => 25000,
            'min_order_amount' => 100000,
            'quota_total' => 10,
            'quota_used' => 0,
            'max_uses_per_user' => 1,
            'is_active' => true,
        ]);

        $response = $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/validate', [
                'code' => 'HEMAT50',
                'order_amount' => 200000,
                'user_identifier' => 'user-01',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.calculation.discount_amount', 25000)
            ->assertJsonPath('data.calculation.final_amount', 175000);
    }

    public function test_voucher_rejected_outside_campaign_date_range(): void
    {
        [$merchant, $expiredCampaign] = $this->createMerchantWithCampaign([
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
        ]);

        Voucher::create([
            'campaign_id' => $expiredCampaign->id,
            'code' => 'EXPIRED10',
            'discount_type' => 'fixed',
            'discount_value' => 10000,
            'max_discount' => null,
            'min_order_amount' => 50000,
            'quota_total' => 10,
            'quota_used' => 0,
            'max_uses_per_user' => 1,
            'is_active' => true,
        ]);

        $response = $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/validate', [
                'code' => 'EXPIRED10',
                'order_amount' => 100000,
                'user_identifier' => 'user-02',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'CAMPAIGN_EXPIRED');
    }

    public function test_voucher_rejected_when_order_below_minimum_amount(): void
    {
        [$merchant, $campaign] = $this->createMerchantWithCampaign();

        Voucher::create([
            'campaign_id' => $campaign->id,
            'code' => 'MIN100K',
            'discount_type' => 'fixed',
            'discount_value' => 20000,
            'max_discount' => null,
            'min_order_amount' => 100000,
            'quota_total' => 10,
            'quota_used' => 0,
            'max_uses_per_user' => 1,
            'is_active' => true,
        ]);

        $response = $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/validate', [
                'code' => 'MIN100K',
                'order_amount' => 75000,
                'user_identifier' => 'user-03',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'MIN_ORDER_NOT_MET');
    }

    public function test_voucher_rejected_when_total_quota_is_exhausted(): void
    {
        [$merchant, $campaign] = $this->createMerchantWithCampaign();

        Voucher::create([
            'campaign_id' => $campaign->id,
            'code' => 'HABIS1',
            'discount_type' => 'fixed',
            'discount_value' => 15000,
            'max_discount' => null,
            'min_order_amount' => 50000,
            'quota_total' => 1,
            'quota_used' => 1,
            'max_uses_per_user' => 1,
            'is_active' => true,
        ]);

        $response = $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/redeem', [
                'code' => 'HABIS1',
                'order_id' => 'ORD-QUOTA-01',
                'order_amount' => 100000,
                'user_identifier' => 'user-04',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'QUOTA_EXCEEDED');
    }

    public function test_user_cannot_redeem_same_voucher_more_than_once(): void
    {
        [$merchant, $campaign] = $this->createMerchantWithCampaign();

        Voucher::create([
            'campaign_id' => $campaign->id,
            'code' => 'SEKALI1',
            'discount_type' => 'fixed',
            'discount_value' => 10000,
            'max_discount' => null,
            'min_order_amount' => 50000,
            'quota_total' => 50,
            'quota_used' => 0,
            'max_uses_per_user' => 1,
            'is_active' => true,
        ]);

        $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/redeem', [
                'code' => 'SEKALI1',
                'order_id' => 'ORD-USER-1A',
                'order_amount' => 100000,
                'user_identifier' => 'user-same',
            ])
            ->assertStatus(201);

        $secondAttempt = $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/redeem', [
                'code' => 'SEKALI1',
                'order_id' => 'ORD-USER-1B',
                'order_amount' => 100000,
                'user_identifier' => 'user-same',
            ]);

        $secondAttempt->assertStatus(422)
            ->assertJsonPath('code', 'USER_LIMIT_EXCEEDED');
    }

    public function test_two_vouchers_cannot_be_combined_on_same_order(): void
    {
        [$merchant, $campaign] = $this->createMerchantWithCampaign();

        Voucher::create([
            'campaign_id' => $campaign->id,
            'code' => 'VOUCHER_A',
            'discount_type' => 'fixed',
            'discount_value' => 10000,
            'max_discount' => null,
            'min_order_amount' => 50000,
            'quota_total' => 20,
            'quota_used' => 0,
            'max_uses_per_user' => 1,
            'is_active' => true,
        ]);

        Voucher::create([
            'campaign_id' => $campaign->id,
            'code' => 'VOUCHER_B',
            'discount_type' => 'fixed',
            'discount_value' => 15000,
            'max_discount' => null,
            'min_order_amount' => 50000,
            'quota_total' => 20,
            'quota_used' => 0,
            'max_uses_per_user' => 1,
            'is_active' => true,
        ]);

        $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/redeem', [
                'code' => 'VOUCHER_A',
                'order_id' => 'ORD-COMBO-01',
                'order_amount' => 150000,
                'user_identifier' => 'user-combo',
            ])
            ->assertStatus(201);

        $combineAttempt = $this->withHeaders(['X-API-Key' => $merchant->api_key])
            ->postJson('/api/v1/vouchers/redeem', [
                'code' => 'VOUCHER_B',
                'order_id' => 'ORD-COMBO-01',
                'order_amount' => 150000,
                'user_identifier' => 'user-combo',
            ]);

        $combineAttempt->assertStatus(422)
            ->assertJsonPath('code', 'VOUCHER_CANNOT_BE_COMBINED');
    }
}
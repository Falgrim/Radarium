<?php

namespace Tests\Unit\Services;

use App\Enum\ApiDataTypeEnum;
use App\Enum\PaymentTariffStatusEnum;
use App\Enum\UserTariffStatusEnum;
use App\Models\ApiPostUser;
use App\Models\PaymentTariff;
use App\Models\User;
use App\Models\UserTariff;
use App\Services\Tariff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class CompanyTariffAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'user_role_id' => 1,
            'free_contacts' => 0,
            'first_login_at' => now()->subDays(10),
        ], $attributes));
    }

    protected function makeCompanyPaymentTariff(): PaymentTariff
    {
        return PaymentTariff::create([
            'code' => PaymentTariff::CODE_COMPANY,
            'api_data_type' => ApiDataTypeEnum::Builder->value,
            'title' => 'Компания',
            'description' => 'Безлимитный доступ',
            'price' => 0,
            'period' => 3650,
            'count_contacts' => 999999,
            'status' => PaymentTariffStatusEnum::Active,
        ]);
    }

    protected function attachTariff(User $user, PaymentTariff $paymentTariff, int $left = 10): UserTariff
    {
        return UserTariff::create([
            'user_id' => $user->id,
            'payment_tariff_id' => $paymentTariff->id,
            'api_data_type' => $paymentTariff->api_data_type,
            'period' => $paymentTariff->period,
            'count_contacts' => $paymentTariff->count_contacts,
            'count_contacts_left' => $left,
            'status' => UserTariffStatusEnum::Active,
            'date_start' => now()->subDay(),
            'date_end' => now()->addDays(30),
        ]);
    }

    public function test_company_tariff_grants_specialists_catalog_and_unlimited_contacts(): void
    {
        $user = $this->makeUser();
        $this->attachTariff($user, $this->makeCompanyPaymentTariff());
        Auth::login($user);

        $this->assertTrue($user->hasCompanyTariff());
        $this->assertTrue($user->canAccessSpecialistsCatalog());

        $tariff = new Tariff();
        $this->assertTrue($tariff->checkAccessToOpen());
        $this->assertTrue($tariff->checkContactAccess(ApiPostUser::create([
            'user_id' => 'tg-'.uniqid(),
            'channel_source' => 'telegram',
        ])));
    }

    public function test_regular_tariff_denies_specialists_catalog(): void
    {
        $user = $this->makeUser();
        $paymentTariff = PaymentTariff::create([
            'api_data_type' => ApiDataTypeEnum::Builder->value,
            'title' => '1 месяц',
            'price' => 1000,
            'period' => 30,
            'count_contacts' => 10,
            'status' => PaymentTariffStatusEnum::Active,
        ]);
        $this->attachTariff($user, $paymentTariff);
        Auth::login($user);

        $this->assertFalse($user->hasCompanyTariff());
        $this->assertFalse($user->canAccessSpecialistsCatalog());
    }

    public function test_company_tariff_hidden_from_public_sale_scope(): void
    {
        $this->makeCompanyPaymentTariff();
        PaymentTariff::create([
            'api_data_type' => ApiDataTypeEnum::Builder->value,
            'title' => 'Обычный',
            'price' => 500,
            'period' => 30,
            'count_contacts' => 5,
            'status' => PaymentTariffStatusEnum::Active,
        ]);

        $public = PaymentTariff::query()
            ->where('status', PaymentTariffStatusEnum::Active)
            ->publicForSale()
            ->pluck('title')
            ->all();

        $this->assertContains('Обычный', $public);
        $this->assertNotContains('Компания', $public);
    }
}

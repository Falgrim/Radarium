<?php

namespace Tests\Feature;

use App\Enum\ApiDataTypeEnum;
use App\Enum\PaymentTariffStatusEnum;
use App\Enum\UserTariffStatusEnum;
use App\Models\PaymentTariff;
use App\Models\User;
use App\Models\UserTariff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpecialistsCatalogAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function makeVerifiedUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'user_role_id' => 1,
            'email_verified_at' => now(),
        ], $attributes));
    }

    protected function attachCompanyTariff(User $user): void
    {
        $paymentTariff = PaymentTariff::create([
            'code' => PaymentTariff::CODE_COMPANY,
            'api_data_type' => ApiDataTypeEnum::Builder->value,
            'title' => 'Компания',
            'price' => 0,
            'period' => 3650,
            'count_contacts' => 999999,
            'status' => PaymentTariffStatusEnum::Active,
        ]);

        UserTariff::create([
            'user_id' => $user->id,
            'payment_tariff_id' => $paymentTariff->id,
            'api_data_type' => $paymentTariff->api_data_type,
            'period' => $paymentTariff->period,
            'count_contacts' => $paymentTariff->count_contacts,
            'count_contacts_left' => $paymentTariff->count_contacts,
            'status' => UserTariffStatusEnum::Active,
            'date_start' => now()->subDay(),
            'date_end' => now()->addYear(),
        ]);
    }

    public function test_user_without_company_tariff_is_redirected_from_specialists(): void
    {
        $user = $this->makeVerifiedUser();

        $response = $this->actingAs($user)->get(route('catalog.specialists'));

        $response->assertRedirect(route('catalog.builders'));
        $response->assertSessionHas('show_specialists_locked_modal', true);
    }

    public function test_user_with_company_tariff_passes_specialists_middleware(): void
    {
        $user = $this->makeVerifiedUser();
        $this->attachCompanyTariff($user);

        $response = $this->actingAs($user)->get(route('catalog.specialists'));

        // Middleware пропускает; ответ не редирект на builders с модалкой блокировки.
        $response->assertSessionMissing('show_specialists_locked_modal');
        $this->assertFalse(
            $response->isRedirect() && $response->headers->get('Location') === route('catalog.builders')
        );
    }
}

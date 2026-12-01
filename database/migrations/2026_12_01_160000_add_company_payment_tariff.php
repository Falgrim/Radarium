<?php

use App\Enum\ApiDataTypeEnum;
use App\Enum\PaymentTariffStatusEnum;
use App\Models\PaymentTariff;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Специальный тариф «Компания»: безлимитный доступ к Строителям и Проектировщикам.
     * Не продаётся на витрине — назначается сотрудникам через подписки.
     */
    public function up(): void
    {
        Schema::table('payment_tariffs', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_tariffs', 'code')) {
                $table->string('code', 64)->nullable()->unique()->after('id');
            }
        });

        $exists = DB::table('payment_tariffs')
            ->where('code', PaymentTariff::CODE_COMPANY)
            ->exists();

        if (! $exists) {
            DB::table('payment_tariffs')->insert([
                'code' => PaymentTariff::CODE_COMPANY,
                'api_data_type' => (string) ApiDataTypeEnum::Builder->value,
                'title' => 'Компания',
                'description' => 'Безлимитный доступ для сотрудников компании ко всем разделам: Строители РФ и Проектировщики РФ.',
                'img_banner' => null,
                'price' => 0,
                'count_contacts' => 999999,
                'status' => PaymentTariffStatusEnum::Active->value,
                'period' => 3650,
                'is_hot' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('payment_tariffs')
            ->where('code', PaymentTariff::CODE_COMPANY)
            ->delete();

        Schema::table('payment_tariffs', function (Blueprint $table) {
            if (Schema::hasColumn('payment_tariffs', 'code')) {
                $table->dropUnique(['code']);
                $table->dropColumn('code');
            }
        });
    }
};

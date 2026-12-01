<?php

declare(strict_types=1);

use App\Enum\ApiAiSourceEnum;
use App\Enum\ApiDataTypeEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pass 2 для Qwen хранится в api_channels.ai_promt и в пресете «Qwen 3.5».
 * Дописываем новые правила точечно (как 2026_10_22_190000), ручные правки не затираются.
 * Текст, где якорь не найден, остаётся как есть, а в лог пишется список пропущенных фрагментов.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $channels = DB::table('api_channels as c')
            ->join('api_ais as a', 'a.id', '=', 'c.api_ai_id')
            ->where('c.is_company', ApiDataTypeEnum::Builder->value)
            ->where('a.api_source', ApiAiSourceEnum::OllamaQwen->value)
            ->whereNotNull('c.ai_promt')
            ->where('c.ai_promt', '!=', '')
            ->get(['c.id', 'c.ai_promt']);

        foreach ($channels as $row) {
            $this->patch('api_channels', 'ai_promt', (int) $row->id, (string) $row->ai_promt, $now);
        }

        if (DB::getSchemaBuilder()->hasTable('admin_system_prompt_presets')) {
            $presets = DB::table('admin_system_prompt_presets')
                ->where('scope', 'builder')
                ->where('api_source', ApiAiSourceEnum::OllamaQwen->value)
                ->get(['id', 'body']);

            foreach ($presets as $row) {
                $this->patch('admin_system_prompt_presets', 'body', (int) $row->id, (string) $row->body, $now);
            }
        }
    }

    public function down(): void
    {
        // Прежняя редакция не хранится.
    }

    private function patch(string $table, string $column, int $id, string $text, mixed $now): void
    {
        $skipped = [];
        $new = $text;

        foreach ($this->edits() as [$marker, $anchor, $replacement]) {
            if (str_contains($new, $marker)) {
                continue;
            }
            if (! str_contains($new, $anchor)) {
                $skipped[] = $marker;

                continue;
            }
            $new = str_replace($anchor, $replacement, $new);
        }

        if ($new !== $text) {
            DB::table($table)->where('id', $id)->update([$column => $new, 'updated_at' => $now]);
        }

        if ($skipped !== []) {
            Log::warning('Qwen Pass 2: не найден якорь, вставьте правила вручную', [
                'table' => $table,
                'id' => $id,
                'markers' => $skipped,
            ]);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}> [маркер «уже применено», якорь, замена]
     */
    private function edits(): array
    {
        $a1 = '«кто свободен?», «есть кто на объект?» без описания своей бригады.';
        $a2 = '«туры есть», ставка «р/м²». «Ищем';
        $a3 = 'Не путай с «мы готовы выехать» и «свободна бригада» у исполнителя.';
        $a4 = 'Одно слово «бригада» или «мастер» без предложения выполнить работы — не этот пункт.';
        $a5 = '- «Мы бригада маляров, квартиры под ключ, звоните» → предложение услуги.';

        return [
            ['Разовая подработка:', $a1, $a1.' Разовая подработка: задача инфинитивом и одна сумма без самопрезентации («Ковер постелить 3500», «Собрать и установить 5 800 ₽», «Предлагаю 6500 руб + обед» — платит заказчик). Не строительство: сборка и изготовление мебели, кухни и шкафы на заказ, сайты, баннеры. Если автор сам изготавливает, монтирует, делает кровлю, гидроизоляцию, монолит или обработку металла, в том числе по чертежам, это полевая услуга, а не проектирование.'],
            ['прайс исполнителя с «р/м²»', $a2, '«туры есть», ставка «р/м²» вместе с объёмом и местом; прайс исполнителя с «р/м²» — не вакансия. «Ищем'],
            ['внутри объявления исполнителя («Нужны', $a3, $a3.' Слова «нужны», «объём», «требуются» внутри объявления исполнителя («Нужны разнорабочие? Звоните») найм не означают.'],
            ['освободилась/приехала бригада', $a4, 'Сюда же: «освободилась/приехала бригада», «бригада маляров/универсалов», «ищем объёмы», «ищу прямые заказы», «если есть объём — звоните», «предоставляем рабочих на ваши объекты». Объявление бригады или мастера с перечнем строительных работ и контактом без признаков найма и заказа — услуга, даже без слов «выполним» и «делаем». Одно слово «бригада» или «мастер» без перечня работ — не этот пункт.'],
            ['Освободилась бригада на вентиляцию', $a5, $a5."\n".'- «Освободилась бригада на вентиляцию. Если есть объём, звоните» → предложение услуги.'."\n".'- «Бригада универсалов ищем объёмы: плитка, штукатурка» → предложение услуги.'."\n".'- «Предоставляем разнорабочих на ваши объекты, смена 3500» → предложение услуги.'."\n".'- «Изготовим металлоконструкции по чертежам, кровельные работы» → предложение услуги.'."\n".'- «Ковер постелить и подогнать 3500» → мусор.'."\n".'- «Купили тумбу, собрать и установить 5 800 ₽» → мусор.'],
        ];
    }
};

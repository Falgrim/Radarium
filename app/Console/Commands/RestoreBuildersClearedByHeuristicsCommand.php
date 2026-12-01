<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enum\ApiChannelPostStatusEnum;
use App\Enum\ApiPostAiStatusEnum;
use App\Models\Builder;
use App\Services\CatalogPublicationBuilderNonServiceSignals;
use Illuminate\Console\Command;

/**
 * Возврат на витрину: InModeration + Complete, только если эвристики чистые И автор сам предлагает услугу.
 * Найм/заказ («нужно», «есть объём», прайс за м² без самопрезентации) не возвращается никогда.
 */
class RestoreBuildersClearedByHeuristicsCommand extends Command
{
    protected $signature = 'app:catalog:restore-builders-cleared-by-heuristics
                            {--dry-run : Только список, без записи}
                            {--apply : Вернуть status=Active}';

    protected $description = 'Вернуть в Active builders из модерации, если hard-block эвристики чистые';

    public function handle(CatalogPublicationBuilderNonServiceSignals $signals): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $apply = (bool) $this->option('apply');
        if ($dryRun === $apply) {
            $this->error('Укажите ровно один флаг: --dry-run или --apply');

            return self::FAILURE;
        }

        $candidates = 0;
        $skippedNoOffer = 0;
        $skippedReasons = 0;
        $applied = 0;

        $query = Builder::query()
            ->whereNull('deleted_at')
            ->where('status', ApiPostAiStatusEnum::InModeration)
            ->where('api_channel_post_id', '>', 0)
            ->whereHas('post', static function ($q): void {
                $q->where('ai_parse_status', ApiChannelPostStatusEnum::Complete);
            })
            ->with(['post:id,post,ai_parse_status'])
            ->orderBy('id');

        foreach ($query->cursor() as $builder) {
            $text = trim((string) ($builder->post?->post ?? ''));
            if ($text === '') {
                continue;
            }

            // Любая причина (найм, заказ без оффера, гиг, прайс-заказ) — не возвращаем.
            if ($signals->reasons($text) !== []) {
                ++$skippedReasons;

                continue;
            }

            // Нет самопрезентации исполнителя — это заказ/найм, даже если слов про работы много.
            if (! $signals->looksLikeSelfOffer($text)) {
                ++$skippedNoOffer;

                continue;
            }

            ++$candidates;
            $preview = mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, 90);
            $this->line(sprintf(
                'builder_id=%d post_id=%d preview=%s',
                (int) $builder->id,
                (int) $builder->api_channel_post_id,
                $preview
            ));

            if ($apply) {
                $builder->status = ApiPostAiStatusEnum::Active;
                $builder->save();
                ++$applied;
            }
        }

        $this->info(sprintf(
            'candidates=%d applied=%d skipped_reasons=%d skipped_no_self_offer=%d%s',
            $candidates,
            $applied,
            $skippedReasons,
            $skippedNoOffer,
            $dryRun ? ' (dry-run)' : ''
        ));

        return self::SUCCESS;
    }
}

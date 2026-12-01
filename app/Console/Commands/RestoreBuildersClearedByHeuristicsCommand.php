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
 * Найм/заказ («нужно», «есть объём», «муж на час» без самопрезентации) не возвращается.
 */
class RestoreBuildersClearedByHeuristicsCommand extends Command
{
    protected $signature = 'app:catalog:restore-builders-cleared-by-heuristics
                            {--dry-run : Только список, без записи}
                            {--apply : Вернуть status=Active}
                            {--explain : Показать и отклонённые карточки с причинами}
                            {--match= : Regex по тексту поста (например: металл|кровл|монолит|гидроизол)}';

    protected $description = 'Вернуть в Active builders из модерации, если эвристики чистые и есть самопрезентация исполнителя';

    public function handle(CatalogPublicationBuilderNonServiceSignals $signals): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $apply = (bool) $this->option('apply');
        if ($dryRun === $apply) {
            $this->error('Укажите ровно один флаг: --dry-run или --apply');

            return self::FAILURE;
        }

        $explain = (bool) $this->option('explain');
        $match = trim((string) $this->option('match'));
        $matchRe = $match !== '' ? '/'.str_replace('/', '\/', $match).'/iu' : null;

        $candidates = 0;
        $applied = 0;
        $skippedNoOffer = 0;
        $skippedReasons = 0;
        /** @var array<string, int> */
        $reasonCounts = [];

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
            if ($matchRe !== null && preg_match($matchRe, $text) !== 1) {
                continue;
            }

            $reasons = $signals->reasons($text);
            $selfOffer = $signals->looksLikeSelfOffer($text);
            $preview = mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, 90);

            if ($reasons !== []) {
                ++$skippedReasons;
                foreach ($reasons as $r) {
                    $reasonCounts[$r] = ($reasonCounts[$r] ?? 0) + 1;
                }
                if ($explain) {
                    $this->line(sprintf(
                        'SKIP builder_id=%d post_id=%d reasons=%s self_offer=%s preview=%s',
                        (int) $builder->id,
                        (int) $builder->api_channel_post_id,
                        implode(',', $reasons),
                        $selfOffer ? 'yes' : 'no',
                        $preview
                    ));
                }

                continue;
            }

            if (! $selfOffer) {
                ++$skippedNoOffer;
                if ($explain) {
                    $this->line(sprintf(
                        'SKIP builder_id=%d post_id=%d reasons=- self_offer=no preview=%s',
                        (int) $builder->id,
                        (int) $builder->api_channel_post_id,
                        $preview
                    ));
                }

                continue;
            }

            ++$candidates;
            $this->line(sprintf(
                'RESTORE builder_id=%d post_id=%d preview=%s',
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

        arsort($reasonCounts);
        foreach ($reasonCounts as $code => $n) {
            $this->line(sprintf('  reason %s = %d', $code, $n));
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

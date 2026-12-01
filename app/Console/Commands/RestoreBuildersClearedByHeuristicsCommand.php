<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enum\ApiChannelPostStatusEnum;
use App\Enum\ApiPostAiStatusEnum;
use App\Models\Builder;
use App\Services\CatalogPublicationBuilderNonServiceSignals;
use Illuminate\Console\Command;

/**
 * Возврат на витрину: InModeration + Complete, если эвристики больше не срабатывают
 * (после расширения полевых маркеров / сужения disable).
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

        $hardCodes = CatalogPublicationBuilderNonServiceSignals::pipelineHardBlockReasonCodes();
        $candidates = 0;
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

            $reasons = $signals->reasons($text);
            $hard = array_values(array_intersect($reasons, $hardCodes));
            if ($hard !== []) {
                continue;
            }

            ++$candidates;
            $preview = mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, 90);
            $this->line(sprintf(
                'builder_id=%d post_id=%d soft_reasons=%s preview=%s',
                (int) $builder->id,
                (int) $builder->api_channel_post_id,
                $reasons === [] ? '-' : implode(',', $reasons),
                $preview
            ));

            if ($apply) {
                $builder->status = ApiPostAiStatusEnum::Active;
                $builder->save();
                ++$applied;
            }
        }

        $this->info(sprintf(
            'candidates=%d applied=%d%s',
            $candidates,
            $applied,
            $dryRun ? ' (dry-run)' : ''
        ));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enum\ApiChannelPostStatusEnum;
use App\Enum\ApiPostAiStatusEnum;
use App\Models\Builder;
use App\Models\Specialist;
use App\Services\CatalogPublicationBuilderNonServiceSignals;
use Illuminate\Console\Command;

/**
 * Возврат на витрину: InModeration + Complete, только если эвристики чистые И автор сам предлагает услугу.
 * Найм/заказ («нужно», «есть объём», «муж на час» без самопрезентации) не возвращается.
 *
 * --redirected: дополнительно откатывает ошибочный перенос в проектировщиков
 * (Builder мягко удалён redirect-ом + создан Specialist на этот пост).
 */
class RestoreBuildersClearedByHeuristicsCommand extends Command
{
    protected $signature = 'app:catalog:restore-builders-cleared-by-heuristics
                            {--dry-run : Только список, без записи}
                            {--apply : Вернуть status=Active}
                            {--explain : Показать и отклонённые карточки с причинами}
                            {--match= : Regex по тексту поста (например: металл|кровл|монолит|гидроизол)}
                            {--redirected : Также откатить перенос в проектировщиков}
                            {--since-days=7 : Глубина для --redirected (по deleted_at / created_at specialist)}';

    protected $description = 'Вернуть в Active builders из модерации (и из ошибочного переноса), если эвристики чистые и есть самопрезентация';

    private int $candidates = 0;

    private int $applied = 0;

    private int $skippedNoOffer = 0;

    private int $skippedReasons = 0;

    /** @var array<string, int> */
    private array $reasonCounts = [];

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

        $moderated = Builder::query()
            ->whereNull('deleted_at')
            ->where('status', ApiPostAiStatusEnum::InModeration)
            ->where('api_channel_post_id', '>', 0)
            // Без фильтра по parse_status: неудавшийся redirect переводит пост в InQueue/Error/DontMatch.
            ->with(['post:id,post,ai_parse_status'])
            ->orderBy('id');

        foreach ($moderated->cursor() as $builder) {
            $this->process($builder, $signals, $apply, $explain, $matchRe, false, null);
        }

        if ((bool) $this->option('redirected')) {
            $since = now()->subDays(max(1, (int) $this->option('since-days')));

            $trashed = Builder::onlyTrashed()
                ->where('deleted_at', '>=', $since)
                ->where('api_channel_post_id', '>', 0)
                ->whereIn(
                    'api_post_user_id',
                    Specialist::query()->where('created_at', '>=', $since)->select('api_post_user_id')
                )
                ->with(['post:id,post,ai_parse_status'])
                ->orderBy('id');

            foreach ($trashed->cursor() as $builder) {
                $this->process($builder, $signals, $apply, $explain, $matchRe, true, $since);
            }
        }

        arsort($this->reasonCounts);
        foreach ($this->reasonCounts as $code => $n) {
            $this->line(sprintf('  reason %s = %d', $code, $n));
        }

        $this->info(sprintf(
            'candidates=%d applied=%d skipped_reasons=%d skipped_no_self_offer=%d%s',
            $this->candidates,
            $this->applied,
            $this->skippedReasons,
            $this->skippedNoOffer,
            $dryRun ? ' (dry-run)' : ''
        ));

        return self::SUCCESS;
    }

    private function process(
        Builder $builder,
        CatalogPublicationBuilderNonServiceSignals $signals,
        bool $apply,
        bool $explain,
        ?string $matchRe,
        bool $fromRedirect,
        ?\DateTimeInterface $since,
    ): void {
        $text = trim((string) ($builder->post?->post ?? ''));
        if ($text === '') {
            return;
        }
        if ($matchRe !== null && preg_match($matchRe, $text) !== 1) {
            return;
        }

        $tag = $fromRedirect ? 'REDIRECTED' : 'MODERATED';
        $reasons = $signals->reasons($text);
        $rule = $signals->lastMatch() ?? '-';
        $selfOffer = $signals->looksLikeSelfOffer($text);
        $preview = mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, 90);

        if ($reasons !== []) {
            ++$this->skippedReasons;
            foreach ($reasons as $r) {
                $this->reasonCounts[$r] = ($this->reasonCounts[$r] ?? 0) + 1;
            }
            if ($explain) {
                $this->line(sprintf(
                    'SKIP[%s] builder_id=%d post_id=%d reasons=%s self_offer=%s rule=%s preview=%s',
                    $tag,
                    (int) $builder->id,
                    (int) $builder->api_channel_post_id,
                    implode(',', $reasons),
                    $selfOffer ? 'yes' : 'no',
                    $rule,
                    $preview
                ));
            }

            return;
        }

        if (! $selfOffer) {
            ++$this->skippedNoOffer;
            if ($explain) {
                $this->line(sprintf(
                    'SKIP[%s] builder_id=%d post_id=%d reasons=- self_offer=no preview=%s',
                    $tag,
                    (int) $builder->id,
                    (int) $builder->api_channel_post_id,
                    $preview
                ));
            }

            return;
        }

        ++$this->candidates;
        $this->line(sprintf(
            'RESTORE[%s] builder_id=%d post_id=%d parse=%s preview=%s',
            $tag,
            (int) $builder->id,
            (int) $builder->api_channel_post_id,
            $builder->post?->ai_parse_status?->name ?? '-',
            $preview
        ));

        if (! $apply) {
            return;
        }

        if ($fromRedirect) {
            $builder->restore();
            if ($since !== null) {
                Specialist::query()
                    ->where('api_channel_post_id', $builder->api_channel_post_id)
                    ->where('created_at', '>=', $since)
                    ->delete();
            }
        }

        // Витрина требует Complete; неудавшийся redirect мог оставить пост в InQueue/Error/DontMatch.
        if ($builder->post !== null && $builder->post->ai_parse_status !== ApiChannelPostStatusEnum::Complete) {
            $builder->post->ai_parse_status = ApiChannelPostStatusEnum::Complete;
            $builder->post->save();
        }

        $builder->status = ApiPostAiStatusEnum::Active;
        $builder->save();
        ++$this->applied;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enum\ApiChannelPostStatusEnum;
use App\Enum\ApiDataTypeEnum;
use App\Enum\ApiPostAiStatusEnum;
use App\Enum\DictionaryEnum;
use App\Models\Builder;
use App\Services\CatalogPublicationGate;
use App\Services\Dictionary;
use App\Support\BuilderUnspecifiedSpeciality;
use Illuminate\Console\Command;

/**
 * Бэкфилл: InModeration + Complete без реальной специализации → Active + sentinel.
 */
class PublishUnspecifiedBuilderSpecialities extends Command
{
    protected $signature = 'app:builders:publish_unspecified_speciality
                            {--dry-run : Показать кандидатов без записи}
                            {--apply : Применить изменения}
                            {--limit=0 : Максимум карточек (0 = без лимита)}';

    protected $description = 'Публикация builders в модерации только из‑за отсутствия специализации (метка «Специализация не определена»)';

    public function handle(CatalogPublicationGate $gate, Dictionary $dictionary): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $apply = (bool) $this->option('apply');
        if ($dryRun === $apply) {
            $this->error('Укажите ровно один флаг: --dry-run или --apply');

            return self::FAILURE;
        }

        $limit = max(0, (int) $this->option('limit'));
        $sentinelId = BuilderUnspecifiedSpeciality::ensureExists();

        $query = Builder::query()
            ->whereNull('deleted_at')
            ->where('status', ApiPostAiStatusEnum::InModeration)
            ->where('api_channel_post_id', '>', 0)
            ->whereHas('post', function ($q): void {
                $q->where('ai_parse_status', ApiChannelPostStatusEnum::Complete);
            })
            ->with(['post:id,post,ai_parse_status', 'specialities'])
            ->orderBy('id');

        $candidates = 0;
        $applied = 0;
        $skippedHeuristic = 0;

        foreach ($query->cursor() as $builder) {
            $realIds = BuilderUnspecifiedSpeciality::withoutSentinel(
                $builder->specialities->pluck('dictionary_speciality_id')->map(static fn ($id): int => (int) $id)->all()
            );
            if ($realIds !== []) {
                continue;
            }

            $text = (string) ($builder->post?->post ?? '');
            $decision = $gate->decide(
                ApiDataTypeEnum::Builder,
                $text,
                [$sentinelId],
                [
                    'builder_id' => $builder->id,
                    'api_channel_post_id' => $builder->api_channel_post_id,
                    'command' => self::class,
                ]
            );

            if ($decision['status'] !== ApiPostAiStatusEnum::Active) {
                ++$skippedHeuristic;
                continue;
            }

            ++$candidates;
            if ($limit > 0 && $candidates > $limit) {
                --$candidates;
                break;
            }

            $this->line(sprintf(
                'builder_id=%d user_id=%d post_id=%d',
                $builder->id,
                $builder->api_post_user_id,
                $builder->api_channel_post_id
            ));

            if ($apply) {
                $builder->status = ApiPostAiStatusEnum::Active;
                $builder->save();
                $dictionary->updateRelations(
                    DictionaryEnum::Speciality,
                    'builder',
                    (int) $builder->id,
                    [$sentinelId]
                );
                ++$applied;
            }
        }

        $this->info(sprintf(
            'candidates=%d applied=%d skipped_heuristic=%d%s',
            $candidates,
            $applied,
            $skippedHeuristic,
            $dryRun ? ' (dry-run)' : ''
        ));

        return self::SUCCESS;
    }
}

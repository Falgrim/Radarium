<?php

declare(strict_types=1);

namespace App\Support;

use App\Enum\ApiChannelPostStatusEnum;
use App\Enum\ApiDataTypeEnum;
use App\Enum\ApiPostAiStatusEnum;
use App\Models\DictionarySpeciality;
use Illuminate\Database\Eloquent\Builder;

/**
 * Служебная специализация «Специализация не определена» для витрины builders.
 */
final class BuilderUnspecifiedSpeciality
{
    private static ?int $cachedId = null;

    private static bool $resolved = false;

    public static function title(): string
    {
        return (string) config(
            'catalog_publication_gate.unspecified_speciality_title',
            'Специализация не определена'
        );
    }

    public static function id(): ?int
    {
        if (self::$resolved) {
            return self::$cachedId;
        }

        self::$resolved = true;
        $id = DictionarySpeciality::query()
            ->where('api_data_type_id', ApiDataTypeEnum::Builder)
            ->where('title', self::title())
            ->value('id');

        self::$cachedId = $id !== null ? (int) $id : null;

        return self::$cachedId;
    }

    public static function forgetCache(): void
    {
        self::$cachedId = null;
        self::$resolved = false;
    }

    public static function ensureExists(): int
    {
        $existing = self::id();
        if ($existing !== null) {
            return $existing;
        }

        $row = DictionarySpeciality::query()->firstOrCreate(
            [
                'title' => self::title(),
                'api_data_type_id' => ApiDataTypeEnum::Builder->value,
            ],
            [
                'short_name' => self::title(),
                'parent_id' => null,
                'group_title' => self::title(),
                'key_words' => [],
                'weak_key_words' => [],
                'negative_key_words' => [],
            ]
        );

        self::forgetCache();
        self::$resolved = true;
        self::$cachedId = (int) $row->id;

        return self::$cachedId;
    }

    public static function isUnspecifiedId(?int $id): bool
    {
        if ($id === null) {
            return false;
        }

        $sentinel = self::id();

        return $sentinel !== null && $id === $sentinel;
    }

    /**
     * @param  list<int>  $specialityIds
     * @return list<int>
     */
    public static function withoutSentinel(array $specialityIds): array
    {
        $sentinel = self::id();
        if ($sentinel === null) {
            return array_values(array_map('intval', $specialityIds));
        }

        return array_values(array_filter(
            array_map('intval', $specialityIds),
            static fn (int $id): bool => $id !== $sentinel
        ));
    }

    /**
     * Pivot для карточки: реальные id либо только sentinel.
     *
     * @param  list<int>  $realSpecialityIds
     * @return list<int>
     */
    public static function pivotIdsForCard(array $realSpecialityIds): array
    {
        $real = self::withoutSentinel($realSpecialityIds);
        if ($real !== []) {
            return $real;
        }

        $sentinel = self::id() ?? self::ensureExists();

        return [$sentinel];
    }

    /**
     * Фильтр авторов /builders по speciality_id (с особой семантикой sentinel).
     *
     * @param  Builder<\App\Models\ApiPostUser>  $authorsQuery
     * @param  list<int>  $specialityFilterIds
     */
    public static function constrainAuthorsQuery(Builder $authorsQuery, array $specialityFilterIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $specialityFilterIds)));
        if ($ids === []) {
            return;
        }

        $sentinelId = self::id();
        $hasSentinel = $sentinelId !== null && in_array($sentinelId, $ids, true);
        $realIds = self::withoutSentinel($ids);

        if (! $hasSentinel) {
            $authorsQuery->whereHas('builders', function (Builder $q) use ($realIds): void {
                self::restrictActiveCompleteBuilder($q);
                $q->whereRelation('specialities', function (Builder $s) use ($realIds): void {
                    $s->whereIn('dictionary_speciality_id', $realIds);
                });
            });

            return;
        }

        if ($realIds === []) {
            $authorsQuery->whereDoesntHave('builders', function (Builder $q) use ($sentinelId): void {
                self::restrictActiveCompleteBuilder($q);
                $q->whereHas('specialities', function (Builder $s) use ($sentinelId): void {
                    if ($sentinelId !== null) {
                        $s->where('dictionary_speciality_id', '<>', $sentinelId);
                    }
                });
            });

            return;
        }

        $authorsQuery->where(function (Builder $outer) use ($realIds, $sentinelId): void {
            $outer->whereHas('builders', function (Builder $q) use ($realIds): void {
                self::restrictActiveCompleteBuilder($q);
                $q->whereRelation('specialities', function (Builder $s) use ($realIds): void {
                    $s->whereIn('dictionary_speciality_id', $realIds);
                });
            })->orWhere(function (Builder $q) use ($sentinelId): void {
                $q->whereDoesntHave('builders', function (Builder $b) use ($sentinelId): void {
                    self::restrictActiveCompleteBuilder($b);
                    $b->whereHas('specialities', function (Builder $s) use ($sentinelId): void {
                        if ($sentinelId !== null) {
                            $s->where('dictionary_speciality_id', '<>', $sentinelId);
                        }
                    });
                });
            });
        });
    }

    /**
     * То же для query по карточкам Builder (регионный dropdown и т.п.).
     *
     * @param  Builder<\App\Models\Builder>  $builderQuery
     * @param  list<int>  $specialityFilterIds
     */
    public static function constrainBuildersQuery(Builder $builderQuery, array $specialityFilterIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $specialityFilterIds)));
        if ($ids === []) {
            return;
        }

        $sentinelId = self::id();
        $hasSentinel = $sentinelId !== null && in_array($sentinelId, $ids, true);
        $realIds = self::withoutSentinel($ids);

        if (! $hasSentinel) {
            $builderQuery->whereRelation('specialities', function (Builder $s) use ($realIds): void {
                $s->whereIn('dictionary_speciality_id', $realIds);
            });

            return;
        }

        if ($realIds === []) {
            $builderQuery->whereDoesntHave('user.builders', function (Builder $q) use ($sentinelId): void {
                self::restrictActiveCompleteBuilder($q);
                $q->whereHas('specialities', function (Builder $s) use ($sentinelId): void {
                    if ($sentinelId !== null) {
                        $s->where('dictionary_speciality_id', '<>', $sentinelId);
                    }
                });
            });

            return;
        }

        $builderQuery->where(function (Builder $outer) use ($realIds, $sentinelId): void {
            $outer->whereRelation('specialities', function (Builder $s) use ($realIds): void {
                $s->whereIn('dictionary_speciality_id', $realIds);
            })->orWhere(function (Builder $q) use ($sentinelId): void {
                $q->whereDoesntHave('user.builders', function (Builder $b) use ($sentinelId): void {
                    self::restrictActiveCompleteBuilder($b);
                    $b->whereHas('specialities', function (Builder $s) use ($sentinelId): void {
                        if ($sentinelId !== null) {
                            $s->where('dictionary_speciality_id', '<>', $sentinelId);
                        }
                    });
                });
            });
        });
    }

    /**
     * @param  Builder<\App\Models\Builder>  $q
     */
    private static function restrictActiveCompleteBuilder(Builder $q): void
    {
        $q->whereNotNull('api_channel_post_id')
            ->where('api_channel_post_id', '>', 0)
            ->where('status', ApiPostAiStatusEnum::Active)
            ->whereHas('post', function (Builder $postQuery): void {
                $postQuery->where('ai_parse_status', ApiChannelPostStatusEnum::Complete);
            });
    }
}

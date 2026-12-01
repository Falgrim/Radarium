<?php

namespace App\Repositories;

use App\Enum\ApiDataTypeEnum;
use App\Infrastructures\Repository\Repository;
use App\Models\DictionarySpeciality;
use App\Support\BuilderUnspecifiedSpeciality;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Model;

class DictionarySpecialityRepository extends Repository
{
    /**
     * @throws BindingResolutionException
     */
    protected function setModel(): Model
    {
        return app()->make(DictionarySpeciality::class);
    }

    /**
     * Список уникальных данных по специальности
     *
     * @param  array  $list
     */
    public function getList(ApiDataTypeEnum $type, bool $withEmpty = true): array
    {
        $list = [];

        if ($type === ApiDataTypeEnum::Specialist or $type === ApiDataTypeEnum::Company) {
            $whereHas = 'specialists';
        } elseif ($type === ApiDataTypeEnum::Builder) {
            $whereHas = 'builders';
        } else {
            return $list;
        }

        $collection = $this->getQuery()
            ->select('title', 'id', 'short_name', 'group_title')
            ->where('api_data_type_id', $type);

        if (! $withEmpty) {
            $collection = $collection->whereHas($whereHas);
        }

        $collection = $collection->orderBy('title')->get();
        $sentinelId = $type === ApiDataTypeEnum::Builder ? BuilderUnspecifiedSpeciality::id() : null;

        foreach ($collection as $row) {
            if ($sentinelId !== null && (int) $row->id === $sentinelId) {
                continue;
            }
            if ($row->group_title and $row->group_title != $row->title) {
                $title = $row->group_title.' - '.$row->title;
            } else {
                $title = $row->title;
            }

            $list[$row->id] = [
                'value' => $title,
                'short_name' => $row->short_name,
                'id' => $row->id,
            ];
        }

        if ($type === ApiDataTypeEnum::Builder) {
            $list = $this->prependUnspecifiedSpecialityListItem($list);
        }

        return $list;
    }

    /**
     * Группы для мультиселекта /builders: optgroup + листья; клик по названию группы = id корня (см. expand).
     *
     * @return list<array{title: string, root_id?: int, items: list<array{id: int, value: string, short_name: string|null}>}>
     */
    public function getGroupedForBuilderSearch(ApiDataTypeEnum $type, bool $withEmpty = true): array
    {
        if ($type !== ApiDataTypeEnum::Builder) {
            return [];
        }

        $sentinelId = BuilderUnspecifiedSpeciality::id();

        $rootsQuery = $this->getQuery()
            ->select('id', 'title', 'short_name', 'group_title', 'parent_id')
            ->where('api_data_type_id', $type)
            ->whereNull('parent_id')
            ->orderBy('title');

        if ($sentinelId !== null) {
            $rootsQuery->where('id', '<>', $sentinelId);
        }

        if (! $withEmpty) {
            $rootsQuery->where(function ($q): void {
                $q->whereHas('builders')
                    ->orWhereHas('children', static function ($c): void {
                        $c->whereHas('builders');
                    });
            });
        }

        $roots = $rootsQuery->get();

        $childrenQuery = $this->getQuery()
            ->select('id', 'title', 'short_name', 'group_title', 'parent_id')
            ->where('api_data_type_id', $type)
            ->whereNotNull('parent_id')
            ->orderBy('title');

        if (! $withEmpty) {
            $childrenQuery->whereHas('builders');
        }

        $childrenByParent = $childrenQuery->get()->groupBy('parent_id');

        $groups = [];

        foreach ($roots as $root) {
            $subs = $childrenByParent->get($root->id, collect());
            if ($subs->isEmpty()) {
                $groups[] = [
                    'title' => (string) $root->title,
                    'items' => [[
                        'id' => (int) $root->id,
                        'value' => (string) $root->title,
                        'short_name' => $root->short_name,
                    ]],
                ];

                continue;
            }

            $items = [];
            foreach ($subs as $child) {
                $items[] = [
                    'id' => (int) $child->id,
                    'value' => (string) $child->title,
                    'short_name' => $child->short_name,
                ];
            }

            $groups[] = [
                'title' => (string) $root->title,
                'root_id' => (int) $root->id,
                'items' => $items,
            ];
        }

        return $this->prependUnspecifiedSpecialityGroup($groups);
    }

    /**
     * @param  array<int, array{value: string, short_name: mixed, id: int}>  $list
     * @return array<int, array{value: string, short_name: mixed, id: int}>
     */
    private function prependUnspecifiedSpecialityListItem(array $list): array
    {
        $id = BuilderUnspecifiedSpeciality::id() ?? BuilderUnspecifiedSpeciality::ensureExists();
        $title = BuilderUnspecifiedSpeciality::title();
        $item = [
            'value' => $title,
            'short_name' => $title,
            'id' => $id,
        ];

        return [$id => $item] + $list;
    }

    /**
     * @param  list<array{title: string, root_id?: int, items: list<array{id: int, value: string, short_name: string|null}>}>  $groups
     * @return list<array{title: string, root_id?: int, items: list<array{id: int, value: string, short_name: string|null}>}>
     */
    private function prependUnspecifiedSpecialityGroup(array $groups): array
    {
        $id = BuilderUnspecifiedSpeciality::id() ?? BuilderUnspecifiedSpeciality::ensureExists();
        $title = BuilderUnspecifiedSpeciality::title();

        array_unshift($groups, [
            'title' => $title,
            'items' => [[
                'id' => $id,
                'value' => $title,
                'short_name' => $title,
            ]],
        ]);

        return $groups;
    }

    /**
     * Выбор «вся группа» (id корня) в каталоге = фильтр по всем id этой ветки.
     *
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    public function expandBuilderSearchSpecialityIds(array $ids, ApiDataTypeEnum $type): array
    {
        if ($type !== ApiDataTypeEnum::Builder || $ids === []) {
            return array_values(array_unique(array_map('intval', $ids)));
        }

        $out = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $childIds = $this->getQuery()
                ->where('api_data_type_id', $type)
                ->where('parent_id', $id)
                ->pluck('id')
                ->all();

            if ($childIds !== []) {
                $out = array_merge($out, $childIds, [$id]);
            } else {
                $out[] = $id;
            }
        }

        return array_values(array_unique($out));
    }
}

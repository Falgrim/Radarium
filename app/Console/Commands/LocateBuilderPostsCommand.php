<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ApiChannelPost;
use App\Models\Builder;
use App\Models\Specialist;
use App\Services\CatalogPublicationBuilderNonServiceSignals;
use Illuminate\Console\Command;

/**
 * Диагностика: где сейчас лежат посты по ключевым словам (Builder в т.ч. удалённые, Specialist, вердикт эвристик).
 */
class LocateBuilderPostsCommand extends Command
{
    protected $signature = 'app:catalog:locate-builder-posts
                            {--like=* : Подстрока в тексте поста (можно несколько), например --like=металл --like=кровл}
                            {--days=90 : Глубина по post_date}
                            {--limit=60 : Максимум постов}';

    protected $description = 'Показать, где лежат посты: Builder (с удалёнными) / Specialist, статус разбора, вердикт эвристик';

    public function handle(CatalogPublicationBuilderNonServiceSignals $signals): int
    {
        $likes = array_values(array_filter(array_map('trim', (array) $this->option('like')), static fn ($v): bool => $v !== ''));
        if ($likes === []) {
            $this->error('Укажите хотя бы один --like=слово');

            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $limit = max(1, (int) $this->option('limit'));

        $posts = ApiChannelPost::query()
            ->where('post_date', '>=', now()->subDays($days))
            ->where(static function ($q) use ($likes): void {
                foreach ($likes as $w) {
                    $q->orWhereRaw('LOWER(post) LIKE ?', ['%'.mb_strtolower($w).'%']);
                }
            })
            ->where(static function ($q): void {
                $q->whereIn('id', Builder::withTrashed()->select('api_channel_post_id'))
                    ->orWhereIn('id', Specialist::withTrashed()->select('api_channel_post_id'));
            })
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'post', 'ai_parse_status', 'api_post_user_id']);

        $where = [];
        foreach ($posts as $post) {
            $builders = Builder::withTrashed()->where('api_channel_post_id', $post->id)->get(['id', 'status', 'deleted_at']);
            $specialists = Specialist::withTrashed()->where('api_channel_post_id', $post->id)->get(['id', 'status', 'deleted_at']);

            $b = $builders->map(static fn ($x): string => sprintf(
                'B#%d st=%s%s',
                $x->id,
                is_object($x->status) ? $x->status->name : (string) $x->status,
                $x->deleted_at ? ' DELETED' : ''
            ))->implode(', ');
            $s = $specialists->map(static fn ($x): string => sprintf(
                'S#%d st=%s%s',
                $x->id,
                is_object($x->status) ? $x->status->name : (string) $x->status,
                $x->deleted_at ? ' DELETED' : ''
            ))->implode(', ');

            $text = trim((string) $post->post);
            $reasons = $signals->reasons($text);
            $key = ($b !== '' ? 'builder' : '').($s !== '' ? '+specialist' : '');
            $where[$key] = ($where[$key] ?? 0) + 1;

            $this->line(sprintf(
                'post=%d parse=%s | %s | %s | reasons=%s self_offer=%s rule=%s | %s',
                $post->id,
                is_object($post->ai_parse_status) ? $post->ai_parse_status->name : (string) $post->ai_parse_status,
                $b !== '' ? $b : '-',
                $s !== '' ? $s : '-',
                $reasons === [] ? '-' : implode(',', $reasons),
                $signals->looksLikeSelfOffer($text) ? 'yes' : 'no',
                $signals->lastMatch() ?? '-',
                mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, 80)
            ));
        }

        foreach ($where as $k => $n) {
            $this->line(sprintf('  %s = %d', $k === '' ? 'none' : $k, $n));
        }
        $this->info('posts='.$posts->count());

        return self::SUCCESS;
    }
}

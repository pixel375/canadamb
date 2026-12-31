<?php

namespace App\Support;

use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Models\User;
use App\Support\NewsFeeds\FeedUrl;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NewsPublication
{
    public static function publish(int $article, int $editor, array $data): NewsArticle
    {
        return DB::transaction(function () use ($article, $editor, $data) {
            $initial = NewsArticle::findOrFail($article);
            $source = NewsSource::lockForUpdate()->findOrFail($initial->source_id);
            $item = NewsArticle::lockForUpdate()->findOrFail($article);
            self::editorialActor($editor);
            abort_unless(hash_equals($item->reviewVersion(), $data['version']), 409, 'Article changed. Reload before reviewing.');
            abort_unless(in_array($item->status, ['draft', 'published'], true), 409);
            if (! $source->enabled || $source->reuse !== 'summary-permitted') {
                throw ValidationException::withMessages(['verification' => 'Publication requires an enabled source approved for summary reuse.']);
            }
            if (! app(News::class)->publicationLocationsValid($item)) {
                throw ValidationException::withMessages(['verification' => 'The article must belong to a selectable Manitoba community.']);
            }
            if ($item->sensitive) {
                $url = self::corroboration($item, $data['corroboration_url'] ?? null);
                if (($data['title'] ?? $item->title) !== $item->title || ($data['body'] ?? $item->body) !== $item->body) {
                    throw ValidationException::withMessages(['verification' => 'Revise sensitive drafts before fact-checking; reviewed wording cannot change at publication.']);
                }
                $approval = DB::table('audit_logs')->where('action', 'news.sensitive-reviewed')->where('context->article', $article)
                    ->where('context->version', $item->reviewVersion())->where('context->source_version', $source->configurationVersion())->latest('id')->first();
                $context = $approval ? json_decode($approval->context, true) : [];
                if (! $approval || ! $approval->actor_id || ($context['corroboration_url'] ?? null) !== $url) {
                    throw ValidationException::withMessages(['verification' => 'An authorized editor must review this exact revision and corroborating link first.']);
                }
                self::editorialActor((int) $approval->actor_id);
                if ((int) $approval->actor_id === $editor && ! ModerationAccess::ownSubmissions(User::findOrFail($editor))) {
                    throw ValidationException::withMessages(['verification' => 'A different authorized editor must publish this revision.']);
                }
                ModerationAccess::authorizeSubmissionReview($editor, (int) $approval->actor_id === $editor, 'news-publication', $article);
                $data['corroboration_url'] = $url;
            } elseif (! empty($data['corroboration_url'])) {
                $data['corroboration_url'] = self::corroboration($item, $data['corroboration_url']);
            }
            $publishedAt = $item->published_at ?? now();
            if (! empty($data['publish_at'])) {
                $scheduled = Carbon::createFromFormat('!Y-m-d\\TH:i', $data['publish_at'], 'America/Winnipeg');
                if ($item->sensitive || $item->status !== 'draft' || ! $scheduled || $scheduled->format('Y-m-d\\TH:i') !== $data['publish_at'] || $scheduled->lte(now()) || $scheduled->gt(now()->addDays(30))) {
                    throw ValidationException::withMessages(['publish_at' => 'Only non-sensitive drafts may be scheduled, up to 30 days ahead in Manitoba time.']);
                }
                $publishedAt = $scheduled->timezone(config('app.timezone'));
            }
            self::revision($item, $editor);
            $item->update(array_filter(collect($data)->except(['version', 'publish_at'])->all(), fn ($value) => $value !== null) + [
                'status' => 'published', 'editor_id' => $editor, 'published_at' => $publishedAt,
            ]);
            Audit::record('news.published', $editor, context: ['article' => $item->id]);

            return $item;
        }, attempts: 3);
    }

    public static function editorialActor(int $id): void
    {
        abort_unless(self::activeEditor($id) !== null, 403);
    }

    public static function activeEditor(int $id, bool $automation = false): ?User
    {
        $editor = User::lockForUpdate()->find($id);
        if (! $editor || ! $editor->hasVerifiedEmail() || ! $editor->can('manage-news')
            || ($automation && $editor->role !== 'news_editor') || AccountRestrictions::blocked($id, lock: true)) {
            return null;
        }

        return $editor;
    }

    public static function corroboration(NewsArticle $item, ?string $value): string
    {
        $url = is_string($value) ? FeedUrl::normalize($value) : null;
        if ($url === null || strcasecmp(parse_url($url, PHP_URL_HOST), parse_url($item->source_url, PHP_URL_HOST)) === 0) {
            throw ValidationException::withMessages(['corroboration_url' => 'Sensitive coverage needs an HTTPS corroborating source on another hostname.']);
        }

        return $url;
    }

    public static function revision(NewsArticle $article, int $editor): void
    {
        DB::table('news_revisions')->insert([
            'article_id' => $article->id, 'editor_id' => $editor,
            'snapshot' => json_encode($article->getRawOriginal(), JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}

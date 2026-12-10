<?php

namespace App\Models;

use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A content page (about, terms, privacy, refund policy) written in Markdown.
 */
#[Fillable(['slug', 'title', 'title_bn', 'body', 'body_bn', 'is_published', 'published_at'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory;

    public const FOOTER_CACHE_KEY = 'pages.footer';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::FOOTER_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::FOOTER_CACHE_KEY));
    }

    /**
     * Published pages for the site footer.
     *
     * @return list<array{slug: string, title: string, title_bn: string|null}>
     */
    public static function footerLinks(): array
    {
        return Cache::rememberForever(self::FOOTER_CACHE_KEY, fn () => self::query()->published()->orderBy('title')->get(['slug', 'title', 'title_bn'])->toArray());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function localizedTitle(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' && filled($this->title_bn) ? $this->title_bn : $this->title;
    }

    /**
     * The body as HTML. Raw HTML in the Markdown is escaped and unsafe links are dropped.
     */
    public function html(?string $locale = null): string
    {
        $markdown = ($locale ?? app()->getLocale()) === 'bn' && filled($this->body_bn) ? $this->body_bn : $this->body;

        return Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}

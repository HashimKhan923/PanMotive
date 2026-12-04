<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A how-to article on panmotive.com/guides (Admin → SEO → Guides). */
class Guide extends Model
{
    protected $fillable = ['title', 'slug', 'seo_title', 'excerpt', 'focus_keyword', 'body', 'cover_path', 'parts_path', 'status', 'published_at', 'updated_by'];

    protected $casts = ['published_at' => 'datetime'];

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at && $this->published_at->lte(now());
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** Body as plain text (for word counts, reading time and checks). */
    public function plainText(): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $this->body)), ENT_QUOTES | ENT_HTML5)));
    }

    public function readingMinutes(): int
    {
        return max(1, (int) round(str_word_count($this->plainText()) / 220));
    }
}

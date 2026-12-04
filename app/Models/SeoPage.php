<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The owner's own title, description, heading and intro for one landing page (Admin → SEO → Pages). */
class SeoPage extends Model
{
    protected $fillable = ['path', 'title', 'meta_description', 'heading', 'intro', 'updated_by'];

    /** The intro as safe paragraphs: plain text, a blank line starts a new paragraph. */
    public static function paragraphs(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/u', (string) $text) ?: [])));
    }
}

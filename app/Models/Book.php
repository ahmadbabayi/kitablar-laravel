<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Book extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'language_id',
        'created_by_user_id',
        'isbn',
        'description',
        'keywords',
        'status',
        'allow_comments',
        'view_count',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'allow_comments' => 'boolean',
            'view_count' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The single public visibility rule used by every catalogue and media
     * surface: only published books are visible.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    /**
     * Literal substring search over titles and related author/translator
     * names. The escape character keeps %, _ and ! as user text rather than
     * SQL LIKE pattern syntax.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
        $pattern = '%'.$escaped.'%';

        return $query->where(function (Builder $builder) use ($pattern): void {
            $builder
                ->whereRaw("books.title LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('authors', fn (Builder $people) => $people->whereRaw("people.name LIKE ? ESCAPE '!'", [$pattern]))
                ->orWhereHas('translators', fn (Builder $people) => $people->whereRaw("people.name LIKE ? ESCAPE '!'", [$pattern]));
        });
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'book_person')
            ->wherePivot('role', 'author')
            ->withPivot('role', 'sort_order')
            ->orderByPivot('sort_order')
            ->orderBy('people.name')
            ->orderBy('people.id');
    }

    public function translators(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'book_person')
            ->wherePivot('role', 'translator')
            ->withPivot('role', 'sort_order')
            ->orderByPivot('sort_order')
            ->orderBy('people.name')
            ->orderBy('people.id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'book_tag')
            ->orderBy('tags.name')
            ->orderBy('tags.id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(BookFile::class)->orderBy('id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(BookImage::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function cover(): HasOne
    {
        return $this->hasOne(BookImage::class)->where('role', 'cover');
    }

    public function direction(): string
    {
        return $this->language?->direction === 'rtl' ? 'rtl' : 'ltr';
    }

    public function htmlLang(): string
    {
        return $this->language?->code ?: 'en';
    }

    public function hasCover(): bool
    {
        return $this->cover !== null;
    }
}

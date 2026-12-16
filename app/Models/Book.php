<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Book extends Model
{
    use SoftDeletes;

    public const REVIEW_NONE = 'none';

    public const REVIEW_PENDING = 'pending';

    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_REJECTED = 'rejected';

    protected $fillable = [
        'title',
        'slug',
        'language_id',
        'created_by_user_id',
        'import_identity',
        'isbn',
        'description',
        'keywords',
        'status',
        'allow_comments',
        'featured',
        'view_count',
        'is_member_submission',
        'review_status',
        'submitted_at',
        'reviewed_at',
        'reviewed_by_user_id',
        'moderation_note',
        'removed_at',
        'revision',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'allow_comments' => 'boolean',
            'featured' => 'boolean',
            'view_count' => 'integer',
            'is_member_submission' => 'boolean',
            'revision' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The single public visibility rule used by every catalogue and media
     * surface: only published books that have not been removed are visible.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')->whereNull('removed_at');
    }

    public function scopePendingReview(Builder $query): Builder
    {
        return $query->where('review_status', self::REVIEW_PENDING);
    }

    public function scopeMemberSubmissions(Builder $query): Builder
    {
        return $query->where('is_member_submission', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('featured', true);
    }

    /**
     * Deterministic "recent" ordering for the homepage. This measures when
     * the catalogue record was last updated, not a publication date.
     */
    public function scopeRecentlyUpdated(Builder $query): Builder
    {
        return $query->orderByDesc('updated_at')->orderByDesc('id');
    }

    /**
     * Restrict to books that have a book-file record in one of the public
     * download formats. The existence subquery keeps each book unique even
     * when several files match.
     */
    public function scopeWithDownloadableFormat(Builder $query, string $format): Builder
    {
        $format = strtolower($format);

        return $query->whereHas('files', function (Builder $files) use ($format): void {
            $files->whereRaw('lower(book_files.format) = ?', [$format]);
        });
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isFeatured(): bool
    {
        return (bool) $this->featured;
    }

    public function hasDownloadableFiles(): bool
    {
        return $this->files->contains(fn (BookFile $file) => $file->isDownloadable());
    }

    public function epubFile(): ?BookFile
    {
        return $this->files
            ->first(fn (BookFile $file) => strtolower($file->format) === 'epub');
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(BookFavorite::class);
    }

    public function isMemberSubmission(): bool
    {
        return (bool) $this->is_member_submission;
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    public function isPendingReview(): bool
    {
        return $this->review_status === self::REVIEW_PENDING;
    }

    /**
     * Whether the record may be shown on any public surface. This mirrors the
     * published scope and is used when deciding what favorites may reveal.
     */
    public function isPubliclyVisible(): bool
    {
        return $this->isPublished() && ! $this->isRemoved() && $this->deleted_at === null;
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

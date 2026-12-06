<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookFile extends Model
{
    /**
     * Formats that may be offered as downloads. Everything else (including
     * legacy EXE and APK files) stays private and is not linked or served.
     */
    public const DOWNLOADABLE_FORMATS = ['pdf', 'epub', 'doc', 'txt', 'html'];

    public $timestamps = false;

    protected $fillable = [
        'book_id',
        'original_name',
        'format',
        'path',
        'download_count',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'download_count' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function isDownloadable(): bool
    {
        return in_array(strtolower($this->format), self::DOWNLOADABLE_FORMATS, true);
    }
}

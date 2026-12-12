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

    /**
     * Media types used when serving an eligible download. HTML is always
     * served as an attachment with a non-rendering type.
     */
    public const DOWNLOAD_MIME_TYPES = [
        'pdf' => 'application/pdf',
        'epub' => 'application/epub+zip',
        'doc' => 'application/msword',
        'txt' => 'text/plain; charset=UTF-8',
        'html' => 'application/octet-stream',
    ];

    public $timestamps = false;

    protected $fillable = [
        'book_id',
        'original_name',
        'format',
        'path',
        'mime_type',
        'size',
        'download_count',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'download_count' => 'integer',
            'size' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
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

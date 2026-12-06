<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Language extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'code',
        'label',
        'direction',
    ];

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    public function isRightToLeft(): bool
    {
        return $this->direction === 'rtl';
    }
}

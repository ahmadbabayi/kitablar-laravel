<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class Person extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
    ];

    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'book_person')
            ->withPivot('role', 'sort_order');
    }

    /**
     * Total book_person rows for this person, across every role. This is the
     * value that decides whether the person may be deleted: any link at all,
     * including a translator link or a link to a non-public book, blocks it.
     */
    public function linkCount(): int
    {
        return (int) DB::table('book_person')->where('person_id', $this->getKey())->count();
    }

    /**
     * Distinct books this person is linked to in any role.
     */
    public function linkedBookCount(): int
    {
        return (int) DB::table('book_person')
            ->where('person_id', $this->getKey())
            ->distinct()
            ->count('book_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    public const STATUSES = ['unread', 'read', 'archived'];

    protected $fillable = [
        'user_id',
        'sender_name',
        'email',
        'phone',
        'body',
        'status',
        'read_at',
        'internal_note',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('status', 'unread');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('status', 'archived');
    }

    public function markRead(): void
    {
        $this->forceFill([
            'status' => 'read',
            'read_at' => $this->read_at ?? now(),
        ])->save();
    }

    public function markUnread(): void
    {
        $this->forceFill([
            'status' => 'unread',
            'read_at' => null,
        ])->save();
    }

    public function archive(): void
    {
        $this->forceFill(['status' => 'archived'])->save();
    }

    public function restoreFromArchive(): void
    {
        $this->forceFill([
            'status' => 'unread',
            'read_at' => null,
        ])->save();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProposalNote extends Model
{
    protected $fillable = [
        'proposal_id',
        'user_id',
        'body',
    ];

    protected static function booted()
    {
        // Delete one by one so each stored file is removed from disk too.
        static::deleting(function (ProposalNote $note) {
            $note->files->each->delete();
        });
    }

    public function files(): HasMany
    {
        return $this->hasMany(ProposalNoteFile::class)->orderBy('id');
    }

    /**
     * Text shown on the list for this entry: its text, or its file names.
     */
    public function summary(): string
    {
        return $this->body ?: $this->files->pluck('name')->implode(', ');
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the given user may delete this note: the author, or an admin.
     */
    public function editableBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->isAdmin() || $this->user_id === $user->id;
    }
}

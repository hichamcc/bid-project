<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

    /**
     * Add an entry holding the uploaded files. If anything fails, the entry is
     * rolled back and the files already written to disk are removed.
     *
     * @param  UploadedFile[]  $files
     */
    public static function createWithFiles(Proposal $proposal, ?int $userId, array $files): self
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($proposal, $userId, $files, &$stored) {
                $note = $proposal->notes()->create(['user_id' => $userId]);

                foreach ($files as $file) {
                    $path = $file->store("proposal-files/{$proposal->id}", ProposalNoteFile::DISK);
                    $stored[] = $path;
                    $note->files()->create([
                        'path' => $path,
                        'name' => $file->getClientOriginalName(),
                        'size' => $file->getSize(),
                    ]);
                }

                return $note;
            });
        } catch (\Throwable $e) {
            Storage::disk(ProposalNoteFile::DISK)->delete($stored);
            throw $e;
        }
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

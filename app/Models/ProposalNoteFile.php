<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file attached to a proposal entry. Stored on the private disk and served
 * through a logged-in route (proposals carry pricing).
 */
class ProposalNoteFile extends Model
{
    public const DISK = 'local';

    protected $fillable = [
        'proposal_note_id',
        'path',
        'name',
        'size',
    ];

    protected static function booted()
    {
        static::deleted(function (ProposalNoteFile $file) {
            Storage::disk(self::DISK)->delete($file->path);
        });
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(ProposalNote::class, 'proposal_note_id');
    }

    /**
     * Human-readable size, e.g. "1.2 MB".
     */
    public function sizeForHumans(): string
    {
        $size = (float) $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($size < 1024 || $unit === 'GB') {
                return ($unit === 'B' ? (int) $size : round($size, 1)) . ' ' . $unit;
            }
            $size /= 1024;
        }

        return '';
    }
}

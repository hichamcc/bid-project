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

    /**
     * Upload rules for a files[] input (the "+ Add" popup and the create form).
     */
    public static function rules(string $field, bool $required): array
    {
        return [
            $field        => ($required ? 'required' : 'nullable') . '|array|max:10',
            "{$field}.*"  => 'file|mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,eml,msg|max:20480',
        ];
    }

    public static function messages(string $field): array
    {
        return [
            "{$field}.required"   => 'Choose a file to attach.',
            "{$field}.max"        => 'Attach up to 10 files at a time.',
            "{$field}.*.mimes"    => 'Files must be PDF, Word, Excel, images or emails (.eml/.msg).',
            "{$field}.*.max"      => 'Each file must be 20 MB or smaller.',
            "{$field}.*.uploaded" => 'A file failed to upload (it may be too large).',
        ];
    }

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

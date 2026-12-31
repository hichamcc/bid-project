<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Proposal extends Model
{
    use HasFactory;

    /**
     * Follow-ups (dates, responses, email attachments) are no longer used — management
     * decision, Dec 2026. Their fields are hidden from the list, grid, forms, details page
     * and reports; existing data is kept (the GC page Emails tab still shows old emails).
     * Set to true to show them again.
     */
    public const FOLLOW_UPS_ENABLED = false;

    // Statuses that can be picked in forms, filters and bulk edit.
    public const STATUSES = [
        'open'     => 'Open',
        'closed'   => 'Closed',
        'closed_no_activity' => 'Closed – No Further Activity',
        'on_hold'  => 'On Hold',
    ];

    // Labels for display: the pickable statuses plus retired ones that older
    // proposals may still have ("inactive" was removed at the client's request).
    public const STATUS_LABELS = self::STATUSES + [
        'inactive' => 'Inactive',
    ];

    protected $fillable = [
        'project_id',
        'job_number',
        'status',
        'submission_date',
        'responded',
        'first_follow_up_date',
        'first_follow_up_respond',
        'first_follow_up_attachment',
        'second_follow_up_date',
        'second_follow_up_respond',
        'second_follow_up_attachment',
        'third_follow_up_date',
        'third_follow_up_respond',
        'third_follow_up_attachment',
        'fourth_follow_up_date',
        'fourth_follow_up_respond',
        'fourth_follow_up_attachment',
        'price_original',
        'price_ve',
        'result_gc',
        'result_art',
        'gc_price',
    ];

    protected $casts = [
        'submission_date' => 'date',
        'first_follow_up_date' => 'date',
        'second_follow_up_date' => 'date',
        'third_follow_up_date' => 'date',
        'fourth_follow_up_date' => 'date',
        'price_original' => 'decimal:2',
        'price_ve' => 'decimal:2', 
        'gc_price' => 'decimal:2',
    ];

    protected static function booted()
    {
        // The DB cascade removes the entries but not their stored files.
        static::deleting(function (Proposal $proposal) {
            $proposal->notes()->with('files')->get()->each->delete();
        });

        // Read the uploaded follow-up emails into gc_emails (GC page > Emails tab).
        // A failure here must never block saving the proposal.
        static::saved(function (Proposal $proposal) {
            $fields = array_map(fn ($prefix) => "{$prefix}_follow_up_attachment", GcEmail::FOLLOW_UPS);

            if ($proposal->wasRecentlyCreated || $proposal->wasChanged($fields)) {
                try {
                    GcEmail::syncProposal($proposal);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /**
     * Get the project that owns the proposal
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Notes on this proposal, oldest first
     */
    public function notes(): HasMany
    {
        return $this->hasMany(ProposalNote::class)->orderBy('created_at');
    }

    /**
     * Emails read from the follow-up attachments
     */
    public function emails(): HasMany
    {
        return $this->hasMany(GcEmail::class);
    }

    /**
     * Most recent note (for the list view)
     */
    public function latestNote(): HasOne
    {
        return $this->hasOne(ProposalNote::class)->latestOfMany();
    }

    /**
     * Get formatted status label
     */
    public function getStatusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? '-';
    }

    /**
     * Get GC result badge color
     */
    public function getGcResultColor(): string
    {
        return match($this->result_gc) {
            'win' => 'green',
            'loss' => 'red',
            default => 'yellow'
        };
    }

    /**
     * Get ART result badge color  
     */
    public function getArtResultColor(): string
    {
        return match($this->result_art) {
            'win' => 'green',
            'loss' => 'red',
            default => 'yellow'
        };
    }

    /**
     * Get formatted GC result
     */
    public function getFormattedGcResult(): string
    {
        return $this->result_gc ? ucfirst($this->result_gc) : 'Pending';
    }

    /**
     * Get formatted ART result
     */
    public function getFormattedArtResult(): string
    {
        return $this->result_art ? ucfirst($this->result_art) : 'Pending';
    }

    /**
     * Calculate VE savings amount
     */
    public function getVESavings(): ?float
    {
        if ($this->price_original && $this->price_ve) {
            return $this->price_original - $this->price_ve;
        }
        return null;
    }

    /**
     * Calculate VE savings percentage
     */
    public function getVESavingsPercentage(): ?float
    {
        if ($this->price_original && $this->price_ve && $this->price_original > 0) {
            return (($this->price_original - $this->price_ve) / $this->price_original) * 100;
        }
        return null;
    }

    /**
     * Scope for GC winning proposals
     */
    public function scopeGcWins($query)
    {
        return $query->where('result_gc', 'win');
    }

    /**
     * Scope for GC losing proposals
     */
    public function scopeGcLosses($query)
    {
        return $query->where('result_gc', 'loss');
    }

    /**
     * Scope for ART winning proposals
     */
    public function scopeArtWins($query)
    {
        return $query->where('result_art', 'win');
    }

    /**
     * Scope for ART losing proposals
     */
    public function scopeArtLosses($query)
    {
        return $query->where('result_art', 'loss');
    }

    /**
     * Scope for proposals with GC results
     */
    public function scopeWithGcResults($query)
    {
        return $query->whereNotNull('result_gc');
    }

    /**
     * Scope for proposals with ART results
     */
    public function scopeWithArtResults($query)
    {
        return $query->whereNotNull('result_art');
    }

    /**
     * Get formatted response status
     */
    public function getFormattedResponse(string $field): string
    {
        return $this->$field ? ucfirst($this->$field) : '-';
    }
}
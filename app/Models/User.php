<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use App\Models\EstimatorOffDay;
use App\Models\Project;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'role',
        'password',
        'weight',
        'MU',
        'NON_MU',
        'location',
        'is_active',
        'deactivated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isEstimator(): bool
    {
        return $this->role === 'estimator';
    }

    public function isHeadEstimator(): bool
    {
        return $this->role === 'head_estimator';
    }

    public function isBidCoordinator(): bool 
    {
        return $this->role === 'bid_coordinator';
    }
    

        /**
     * Get projects assigned to this user
     */
    public function assignedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'assigned_to');
    }

    public function offDays(): HasMany
    {
        return $this->hasMany(EstimatorOffDay::class, 'user_id');
    }

    /**
     * Distribution jobs this user is (or was) on.
     */
    public function allocations(): BelongsToMany
    {
        return $this->belongsToMany(Allocation::class, 'allocation_user')
                    ->withPivot('status')
                    ->withTimestamps();
    }

    /**
     * Users who can be given new work. Deactivated users keep their history
     * but are left out of pickers, auto-assignment, workload and emails.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Estimators for an assign/edit picker: the active ones, plus anyone in
     * $keepIds (the current assignee) so editing doesn't silently drop them.
     */
    public static function estimatorOptions(iterable $keepIds = []): Collection
    {
        $keepIds = collect($keepIds)->filter()->map(fn ($id) => (int) $id)->all();

        return static::whereIn('role', ['estimator', 'head_estimator'])
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keepIds))
            ->orderBy('name')
            ->get();
    }

    /**
     * Upcoming work still on this user, which needs someone else before they
     * can be deactivated: Open distribution jobs due today or later, and
     * projects outside Distribution that are still being worked.
     *
     * @return Collection<int, array{label: string, due: ?string, url: string}>
     */
    public function openJobs(): Collection
    {
        $today = now()->startOfDay();

        $jobs = $this->allocations()
            ->wherePivot('status', 'open')
            ->where(fn ($q) => $q->whereDate('assigned_date', '>=', $today)->orWhereNull('assigned_date'))
            ->orderBy('assigned_date')
            ->get()
            ->map(fn (Allocation $a) => [
                'label' => trim($a->job_number . ' — ' . $a->project_name, ' —'),
                'due'   => $a->assigned_date?->format('M d, Y'),
                'url'   => route('admin.allocation.edit', $a),
            ]);

        $projects = $this->assignedProjects()
            ->whereNull('allocation_id')
            ->whereNotIn('status', ['SUBMITTED', 'DECLINED', 'GC NONRESPONSIVE!!', 'CANCELLED', 'cancelled', 'completed'])
            ->where(fn ($q) => $q->whereDate('due_date', '>=', $today)->orWhereNull('due_date'))
            ->orderBy('due_date')
            ->get()
            ->map(fn (Project $p) => [
                'label' => $p->name,
                'due'   => $p->due_date?->format('M d, Y'),
                'url'   => route('admin.projects.edit', $p),
            ]);

        return $jobs->concat($projects)->values();
    }

    /**
     * Whether deleting this user would lose history (jobs, projects, remarks,
     * scope reviews). Such users are deactivated instead.
     */
    public function hasHistory(): bool
    {
        return $this->allocations()->exists()
            || $this->assignedProjects()->exists()
            || ProjectRemark::where('user_id', $this->id)->exists()
            || ScopeReview::where('assigned_estimator_id', $this->id)->exists();
    }
}

<?php

namespace App\Models;

use App\Enums\Axis;
use App\Enums\PermitStatus;
use App\Support\References;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * برقية: the drivers of one trader for one axis, whom a factory puts forward for the security permit. Written only by
 * the actions in App\Permits (ADR 0030).
 *
 * @property Axis $axis
 * @property PermitStatus $status
 * @property Carbon|null $ends_on
 */
#[Fillable(['merchant_id', 'loading_site_id', 'axis', 'status', 'sent_at', 'approved_at', 'ends_on', 'notes', 'created_by'])]
class PermitList extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'draft'];

    protected static function booted(): void
    {
        static::creating(function (PermitList $list): void {
            $list->reference ??= References::next('BR');
        });
    }

    protected function casts(): array
    {
        return ['axis' => Axis::class, 'status' => PermitStatus::class, 'sent_at' => 'datetime', 'approved_at' => 'datetime', 'ends_on' => 'date'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'ends_on'])->logOnlyDirty()->dontLogEmptyChanges()->useLogName('permits');
    }

    /** @return BelongsTo<Organization, $this> whose drivers they are; null for our own stock */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'merchant_id')->withTrashed();
    }

    /** @return BelongsTo<Site, $this> the factory */
    public function loadingSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'loading_site_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<PermitName, $this> */
    public function names(): HasMany
    {
        return $this->hasMany(PermitName::class);
    }

    /**
     * Its drivers may load on this day.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query, ?string $day = null): void
    {
        $query->where('status', PermitStatus::Approved)->where('ends_on', '>=', $day ?? Load::today());
    }

    /** Approved, but its time is over. */
    public function isOver(): bool
    {
        return $this->status === PermitStatus::Ended || ($this->status === PermitStatus::Approved && (string) $this->ends_on?->toDateString() < Load::today());
    }

    /** The state people see: one whose time is over needs no one to say so. */
    public function shownStatus(): PermitStatus
    {
        return $this->isOver() ? PermitStatus::Ended : $this->status;
    }

    /** The company the drivers load for, as the factory reads it. */
    public function company(?string $locale = null): string
    {
        return $this->merchant->name ?? (string) config('sarh.legal_name.'.($locale ?? app()->getLocale()));
    }
}

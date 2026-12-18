<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffReport extends Model
{
    use HasUuids;

    public const URGENCIES = ['darurat', 'segera', 'biasa'];

    public const STATUSES = ['baru', 'approval', 'ditindaklanjuti'];

    protected $fillable = [
        'reporter_id',
        'school_id',
        'addressee',
        'content',
        'urgency',
        'status',
        'response',
        'responded_at',
        'responded_by',
    ];

    protected function casts(): array
    {
        return [
            'responded_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(StaffReportAttachment::class);
    }

    /**
     * Super admins see every report, school admins see their school,
     * and everyone else sees only the reports they wrote.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('school_admin')) {
            if (! $user->school_id) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('school_id', $user->school_id);
        }

        return $query->where('reporter_id', $user->id);
    }

    public function canBeViewedBy(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('school_admin')) {
            return $user->school_id !== null && $this->school_id === $user->school_id;
        }

        return $this->reporter_id === $user->id;
    }

    public function toListItem(): array
    {
        $this->loadMissing(['attachments', 'reporter.roles', 'reporter.school', 'responder']);

        return [
            'id' => $this->id,
            'addressee' => $this->addressee,
            'content' => $this->content,
            'urgency' => $this->urgency,
            'status' => $this->status,
            'response' => $this->response,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'responded_at' => $this->responded_at?->toIso8601String(),
            'responded_by' => $this->responder?->name,
            'reporter' => [
                'id' => $this->reporter?->id,
                'name' => $this->reporter?->name,
                'role' => $this->reporter?->roleNames()->first(),
                'school' => $this->reporter?->school?->name,
            ],
            'attachments' => $this->attachments->map(fn (StaffReportAttachment $attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => $attachment->size,
                'is_image' => str_starts_with((string) $attachment->mime, 'image/'),
                'url' => '/laporan/'.$this->id.'/lampiran/'.$attachment->id,
                'download_url' => '/laporan/'.$this->id.'/lampiran/'.$attachment->id.'?download=1',
            ])->values()->all(),
        ];
    }
}

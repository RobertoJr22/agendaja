<?php

namespace App\Models;

use App\Enums\ComplaintAbout;
use App\Enums\ComplaintStatus;
use App\Models\Concerns\FiltersContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reclamação privada de um cliente sobre uma marcação concluída. Só o dono a vê. */
class Complaint extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['body', 'reply'];

    protected $fillable = ['booking_id', 'staff_member_id', 'about', 'body', 'status', 'reply', 'replied_at', 'resolved_at'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return [
            'about' => ComplaintAbout::class,
            'status' => ComplaintStatus::class,
            'replied_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', ComplaintStatus::Open);
    }

    public function isOpen(): bool
    {
        return $this->status === ComplaintStatus::Open;
    }
}

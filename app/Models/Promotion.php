<?php

namespace App\Models;

use App\Models\Concerns\FiltersContent;
use App\Support\ImageUpload;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Promoção de um negócio: feita a partir de um modelo da equipa (PromoType) ou à medida.
 * O dono preenche e publica logo; o sistema escreve o texto e calcula o desconto em cada marcação.
 * A equipa do AgendaJá acompanha e pode tirá-la do ar.
 */
class Promotion extends Model
{
    use FiltersContent;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['title', 'description', 'gift', 'conditions'];

    public const STATUSES = [
        'active' => ['Ativa', 'emerald'],
        'paused' => ['Pausada', 'zinc'],
        'ended' => ['Terminada', 'zinc'],
    ];

    public const BENEFITS = [
        'percent' => 'Desconto em %',
        'amount' => 'Desconto em Kz',
        'gift' => 'Uma oferta',
    ];

    /** Aniversário: quantos dias vale a oferta, a contar do dia dos anos. */
    public const BIRTHDAY_DAYS = [1, 3, 7, 15, 30];

    /** 0 = domingo … 6 = sábado (como o Carbon). */
    public const WEEKDAYS = [1 => 'segundas', 2 => 'terças', 3 => 'quartas', 4 => 'quintas', 5 => 'sextas', 6 => 'sábados', 0 => 'domingos'];

    protected $fillable = [
        'promo_type_id', 'mechanic', 'benefit', 'value', 'gift', 'service_ids', 'valid_days', 'starts_on', 'ends_on',
        'weekdays', 'time_from', 'time_to', 'title', 'description', 'conditions', 'image_path', 'status',
    ];

    /** Os opcionais começam vazios (para se poderem ler antes de guardar). */
    protected $attributes = [
        'value' => null, 'gift' => null, 'service_ids' => null, 'valid_days' => null, 'starts_on' => null, 'ends_on' => null,
        'weekdays' => null, 'time_from' => null, 'time_to' => null, 'title' => null, 'description' => null, 'conditions' => null,
        'image_path' => null, 'published_at' => null, 'removed_reason' => null,
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'service_ids' => 'array',
            'weekdays' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'published_at' => 'datetime',
            'valid_days' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Promotion $p) => ImageUpload::delete($p->image_path));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PromoType::class, 'promo_type_id');
    }

    /** Ativa e ainda não acabou (as que começam mais tarde já aparecem, com as datas). */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', 'active')->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
    }

    /** Em curso (para não haver duas do mesmo modelo): ativa ou pausada. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['active', 'paused']);
    }

    public function isLive(): bool
    {
        return $this->status === 'active' && (! $this->ends_on || $this->ends_on->endOfDay()->isFuture());
    }

    public function icon(): string
    {
        return PromoType::MECHANICS[$this->mechanic][2] ?? 'gift';
    }

    /** Nome do modelo ("Oferta de aniversário") ou «Promoção à medida». */
    public function kindLabel(): string
    {
        return $this->type?->name ?? 'Promoção à medida';
    }

    // ---------------------------------------------------------------- Texto

    /** "20% de desconto", "1.000 Kz de desconto", "Lavagem grátis". */
    public function benefitLabel(): string
    {
        if ($this->benefit !== 'gift' && ! $this->value) {
            return $this->benefit === 'percent' ? '…% de desconto' : '… Kz de desconto';
        }

        return match ($this->benefit) {
            'percent' => rtrim(rtrim(number_format((float) $this->value, 1, ',', ''), '0'), ',').'% de desconto',
            'amount' => format_kz($this->value).' de desconto',
            default => (string) ($this->gift ?: '…'),
        };
    }

    /** O título que o cliente vê: o do dono, ou um escrito pelo sistema. */
    public function title(): string
    {
        if (filled($this->title)) {
            return $this->title;
        }

        $services = $this->serviceNames();
        $what = $this->benefitLabel().($services ? ' em '.$services : '');

        return match ($this->mechanic) {
            'birthday' => $what.' no seu aniversário 🎂',
            'first_visit' => $what.' na primeira visita',
            default => $what,
        };
    }

    /** "Corte e Barba" (vazio quando vale para tudo). */
    public function serviceNames(): string
    {
        if (empty($this->service_ids)) {
            return '';
        }

        $names = Service::query()->whereIn('id', $this->service_ids)->orderBy('name')->pluck('name');

        return $names->count() > 3 ? $names->take(2)->join(', ').' e mais '.($names->count() - 2) : $names->join(', ', ' e ');
    }

    /** "Na semana dos anos", "De 20 dez a 31 dez", "Às terças e quartas, das 09:00 às 12:00". */
    public function whenLine(): string
    {
        $parts = [];

        if ($this->mechanic === 'birthday') {
            $parts[] = match ($this->valid_days ?: 7) {
                1 => 'no dia dos anos',
                7 => 'na semana dos anos',
                default => 'nos '.$this->valid_days.' dias a seguir aos anos',
            };
        }
        if ($this->mechanic === 'first_visit') {
            $parts[] = 'na primeira visita';
        }
        if ($this->starts_on && $this->ends_on) {
            $parts[] = $this->starts_on->isSameDay($this->ends_on)
                ? 'só a '.$this->starts_on->translatedFormat('j M')
                : 'de '.$this->starts_on->translatedFormat('j M').' a '.$this->ends_on->translatedFormat('j M');
        } elseif ($this->ends_on) {
            $parts[] = 'até '.$this->ends_on->translatedFormat('j M');
        } elseif ($this->starts_on) {
            $parts[] = 'a partir de '.$this->starts_on->translatedFormat('j M');
        }
        if ($days = $this->weekdayNames()) {
            $parts[] = 'às '.$days;
        }
        if ($this->time_from && $this->time_to) {
            $parts[] = 'das '.substr($this->time_from, 0, 5).' às '.substr($this->time_to, 0, 5);
        }

        return $parts ? Str::ucfirst(implode(', ', $parts)) : 'Em todas as marcações';
    }

    /** "terças e quartas" (vazio quando são todos os dias). */
    public function weekdayNames(): string
    {
        $days = collect($this->weekdays ?? [])->map(fn ($d) => (int) $d);
        if ($days->isEmpty() || $days->count() === 7) {
            return '';
        }

        return collect(self::WEEKDAYS)->only($days->all())->join(', ', ' e ');
    }

    /** O texto da promoção: o do dono, mais quando vale e as condições. */
    public function body(): string
    {
        return trim(($this->description ? rtrim($this->description, '. ').'. ' : '').$this->whenLine().'.'.($this->conditions ? ' '.$this->conditions : ''));
    }

    public function statusLabel(): string
    {
        return $this->status === 'active' && ! $this->isLive() ? 'Terminada' : (self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function statusColor(): string
    {
        return $this->status === 'active' && ! $this->isLive() ? 'zinc' : (self::STATUSES[$this->status][1] ?? 'zinc');
    }

    public function imageUrl(): ?string
    {
        return ImageUpload::smallUrl($this->image_path);
    }

    // ---------------------------------------------------------------- Regras

    /** A data e a hora da marcação cabem nas datas, dias e horas da promoção? */
    public function fitsTime(CarbonInterface $at): bool
    {
        if ($this->starts_on && $at->lt($this->starts_on->startOfDay())) {
            return false;
        }
        if ($this->ends_on && $at->gt($this->ends_on->endOfDay())) {
            return false;
        }
        if (! empty($this->weekdays) && ! in_array($at->dayOfWeek, array_map('intval', $this->weekdays), true)) {
            return false;
        }
        if ($this->time_from && $this->time_to) {
            $time = $at->format('H:i');
            if ($time < substr($this->time_from, 0, 5) || $time >= substr($this->time_to, 0, 5)) {
                return false;
            }
        }

        return true;
    }

    /** O valor, dos serviços escolhidos, em que a promoção vale (todos, se não limitou). */
    public function eligibleAmount(Collection $services): float
    {
        $eligible = empty($this->service_ids) ? $services : $services->whereIn('id', array_map('intval', $this->service_ids));

        return (float) $eligible->sum('price');
    }

    /** Vale para algum dos serviços escolhidos? */
    public function coversServices(Collection $services): bool
    {
        return empty($this->service_ids) || $services->whereIn('id', array_map('intval', $this->service_ids))->isNotEmpty();
    }

    /** O desconto em Kz sobre um valor (nunca mais do que o próprio valor). */
    public function discountOn(float $amount): float
    {
        return match ($this->benefit) {
            'percent' => round($amount * min(100, (float) $this->value) / 100, 2),
            'amount' => min((float) $this->value, $amount),
            default => 0.0,
        };
    }
}

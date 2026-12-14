<?php

namespace App\Models;

use App\Enums\BusinessCategory;
use App\Enums\BusinessMode;
use App\Enums\LateFeeType;
use App\Enums\ServiceLocation;
use App\Models\Concerns\FiltersContent;
use App\Services\Availability;
use App\Services\TableAvailability;
use App\Support\ImageUpload;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class Business extends Model
{
    use FiltersContent, HasFactory;

    /** Campos verificados pelo filtro de conteúdo (+18 e palavrões). */
    protected array $filtered = ['name', 'description', 'notice'];

    protected $fillable = [
        'name', 'slug', 'phone', 'whatsapp', 'mode', 'accepts_reservations', 'reservation_minutes', 'reservation_step_minutes', 'max_party_online', 'checkin_time', 'checkout_time', 'min_nights', 'stay_cancel_days', 'rent_hours', 'rent_days', 'rent_months', 'min_hours', 'prep_minutes', 'address', 'description', 'notice', 'logo_path', 'cover_path',
        'category', 'category_other', 'municipality', 'neighborhood', 'landmark', 'latitude', 'longitude',
        'home_zones', 'home_fee', 'home_travel_minutes',
        'buffer_minutes', 'min_notice_minutes', 'max_days_ahead',
        'cancel_deadline_minutes', 'tolerance_minutes',
        'max_active_bookings_per_phone', 'no_show_block_threshold',
        'late_fee_enabled', 'late_fee_type', 'late_fee_value',
        'loyalty_visits', 'loyalty_reward', 'rebook_days', 'weekly_summary', 'auto_deals',
        'deposit_enabled', 'deposit_type', 'deposit_value', 'deposit_hours', 'pay_iban', 'pay_express', 'pay_holder',
    ];

    /** Valores por defeito (iguais aos da base de dados), disponíveis logo após create(). */
    protected $attributes = [
        'buffer_minutes' => 0,
        'min_notice_minutes' => 60,
        'max_days_ahead' => 30,
        'cancel_deadline_minutes' => 120,
        'tolerance_minutes' => 15,
        'max_active_bookings_per_phone' => 2,
        'no_show_block_threshold' => 3,
        'late_fee_enabled' => false,
        'home_travel_minutes' => 30,
        'deposit_enabled' => false,
        'deposit_type' => 'percent',
        'deposit_hours' => 2,
    ];

    protected function casts(): array
    {
        return [
            'late_fee_enabled' => 'boolean',
            'checklist_hidden_at' => 'datetime',
            'deposit_enabled' => 'boolean',
            'deposit_value' => 'decimal:2',
            'deposit_hours' => 'integer',
            'late_fee_type' => LateFeeType::class,
            'late_fee_value' => 'decimal:2',
            'category' => BusinessCategory::class,
            'mode' => BusinessMode::class,
            'accepts_reservations' => 'boolean',
            'min_nights' => 'integer',
            'stay_cancel_days' => 'integer',
            'rent_hours' => 'boolean',
            'rent_days' => 'boolean',
            'rent_months' => 'boolean',
            'min_hours' => 'integer',
            'prep_minutes' => 'integer',
            'loyalty_visits' => 'integer',
            'rebook_days' => 'integer',
            'weekly_summary' => 'boolean',
            'auto_deals' => 'boolean',
            'queue_open' => 'boolean',
            'suspended_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'home_zones' => 'array',
            'home_fee' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // Modelo Quarto: os períodos de aluguer começam com os sugeridos para a categoria.
        static::creating(function (Business $business) {
            if ($business->category && ! $business->isDirty(['rent_hours', 'rent_days', 'rent_months'])) {
                $business->fill($business->category->defaultRentPeriods());
            }
        });

        // Todo o negócio começa com um funcionário (com o nome do dono), para poder receber marcações.
        static::created(function (Business $business) {
            $business->staffMembers()->create(['name' => $business->owner?->name ?: $business->name]);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** Promoções (tipos da equipa do AgendaJá, preenchidas pelo dono). */
    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    /** Funcionários ativos que fazem todos estes serviços, pela ordem da equipa. */
    public function eligibleStaff(array $serviceIds = []): Collection
    {
        return $this->staffMembers()->active()->doingAll($serviceIds)->ordered()->get();
    }

    public function queueEntries(): HasMany
    {
        return $this->hasMany(QueueEntry::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Média e número de avaliações: ['avg' => 4.7, 'count' => 12]. Usa reviews_avg_rating/reviews_count
     * se a consulta já os trouxe (Explorar).
     */
    /** O texto que aparece ao partilhar o link do negócio e no Google. */
    public function shareDescription(): string
    {
        $where = collect([$this->neighborhood, $this->municipality])->filter()->join(', ');
        $rating = $this->rating();
        $stars = $rating['count'] >= 3 ? ' ★ '.number_format($rating['avg'], 1, ',', '').' ('.$rating['count'].' avaliações).' : '';
        $action = match (true) {
            $this->isContactOnly() => 'Veja os produtos e fale pelo WhatsApp.',
            $this->usesStays() || $this->usesTables() => 'Reserve online no AgendaJá.',
            default => 'Marque online no AgendaJá, sem chamadas.',
        };

        return trim(collect([
            $this->description ?: trim(($this->categoryLabel() ?? '').($where ? ' em '.$where : '')).'.',
            $action.$stars,
        ])->filter()->join(' '));
    }

    /** Dados para o Google (schema.org LocalBusiness). */
    public function schemaOrg(): array
    {
        $rating = $this->rating();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $this->name,
            'description' => $this->description,
            'url' => url($this->slug),
            'image' => $this->shareImage() ? url($this->shareImage()) : null,
            'telephone' => $this->phone,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $this->address,
                'addressLocality' => $this->neighborhood ?: $this->municipality,
                'addressRegion' => $this->municipality,
                'addressCountry' => 'AO',
            ]),
            'geo' => $this->latitude && $this->longitude ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $this->latitude, 'longitude' => (float) $this->longitude] : null,
            'aggregateRating' => $rating['count'] >= 3 ? ['@type' => 'AggregateRating', 'ratingValue' => round((float) $rating['avg'], 1), 'reviewCount' => $rating['count']] : null,
        ]);
    }

    /** Imagem para a pré-visualização do link: a capa, o logótipo ou a imagem normal do AgendaJá. */
    public function shareImage(): ?string
    {
        return $this->coverUrl() ?? $this->logoUrl();
    }

    public function rating(): array
    {
        $count = (int) ($this->reviews_count ?? $this->reviews()->count());
        $avg = $this->reviews_avg_rating ?? ($count ? $this->reviews()->avg('rating') : null);

        return ['avg' => $count ? round((float) $avg, 1) : null, 'count' => $count];
    }

    /** Quem segue o negócio (favorito sem serviço) e serviços favoritos. */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** Avisos da equipa do AgendaJá (mais recentes primeiro). */
    public function notices(): HasMany
    {
        return $this->hasMany(BusinessNotice::class)->latest();
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class);
    }

    public function blockedPeriods(): HasMany
    {
        return $this->hasMany(BlockedPeriod::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // ── Fotos: logótipo, capa e galeria ─────────────────────────────

    /** Máximo de fotos na galeria. */
    public const MAX_PHOTOS = 12;

    public function photos(): HasMany
    {
        return $this->hasMany(BusinessPhoto::class)->orderBy('position')->orderBy('id');
    }

    public function logoUrl(): ?string
    {
        // O logótipo aparece sempre pequeno: serve a cópia de 192 px.
        return ImageUpload::smallUrl($this->logo_path);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** Capa pequena, para os cartões do Explorar. */
    public function coverSmallUrl(): ?string
    {
        return ImageUpload::smallUrl($this->cover_path);
    }

    // ── Modelo do negócio (docs/PLANO-NEGOCIOS.md) ──────────────────

    /** O modelo do negócio (Serviço por defeito, como os negócios antigos). */
    public function businessMode(): BusinessMode
    {
        return $this->mode ?? BusinessMode::Service;
    }

    /** Modelo Contacto: sem reservas, só página, menu ou catálogo e contacto. */
    public function isContactOnly(): bool
    {
        return $this->businessMode() === BusinessMode::Contact;
    }

    /** Modelo Mesa/lugar (com ou sem reservas ligadas). */
    public function usesTables(): bool
    {
        return $this->businessMode() === BusinessMode::Table;
    }

    /** Mesa/lugar com o interruptor "Aceitar reservas online" ligado. */
    public function takesReservations(): bool
    {
        return $this->usesTables() && $this->accepts_reservations;
    }

    /** Modelo Quarto (com ou sem reservas ligadas). */
    public function usesStays(): bool
    {
        return $this->businessMode() === BusinessMode::Stay;
    }

    /** Quarto com o interruptor "Aceitar reservas online" ligado. */
    public function takesStays(): bool
    {
        return $this->usesStays() && $this->accepts_reservations && $this->rentPeriods() !== [];
    }

    /**
     * Os períodos de aluguer ligados pelo dono, por ordem: hour, day, month.
     *
     * @return list<string>
     */
    public function rentPeriods(): array
    {
        return array_keys(array_filter([
            'hour' => (bool) $this->rent_hours,
            'day' => $this->rent_days !== false,
            'month' => (bool) $this->rent_months,
        ]));
    }

    /** "hora", "noite"/"dia" ou "mês", para "Preço por …". */
    public function periodWord(string $period): string
    {
        return match ($period) {
            'hour' => 'hora',
            'month' => 'mês',
            default => $this->stayWords()['per'],
        };
    }

    /** Rent-a-car e salões cobram por dia (o último dia conta); os outros por noite. */
    public function chargesPerDay(): bool
    {
        return in_array($this->category, [BusinessCategory::CarRental, BusinessCategory::EventHall], true);
    }

    /**
     * As palavras do modelo Quarto para este negócio: um hotel tem "quartos" e
     * "noites", um rent-a-car tem "viaturas", "dias" e "levantamento".
     *
     * @return array{unit: string, units: string, new: string, per: string, pers: string, in: string, out: string, inTime: string, outTime: string}
     */
    public function stayWords(): array
    {
        return match ($this->category) {
            BusinessCategory::CarRental => ['unit' => 'viatura', 'units' => 'viaturas', 'new' => 'Nova viatura', 'per' => 'dia', 'pers' => 'dias',
                'in' => 'Levantamento', 'out' => 'Devolução', 'inTime' => 'Hora de levantamento', 'outTime' => 'Hora de devolução'],
            BusinessCategory::EventHall => ['unit' => 'espaço', 'units' => 'espaços', 'new' => 'Novo espaço', 'per' => 'dia', 'pers' => 'dias',
                'in' => 'Primeiro dia', 'out' => 'Último dia', 'inTime' => 'Hora de entrada', 'outTime' => 'Hora de saída'],
            BusinessCategory::Apartment => ['unit' => 'apartamento', 'units' => 'apartamentos', 'new' => 'Novo apartamento', 'per' => 'noite', 'pers' => 'noites',
                'in' => 'Entrada', 'out' => 'Saída', 'inTime' => 'Hora de entrada (check-in)', 'outTime' => 'Hora de saída (check-out)'],
            default => ['unit' => 'quarto', 'units' => 'quartos', 'new' => 'Novo quarto', 'per' => 'noite', 'pers' => 'noites',
                'in' => 'Entrada', 'out' => 'Saída', 'inTime' => 'Hora de entrada (check-in)', 'outTime' => 'Hora de saída (check-out)'],
        };
    }

    /** "mesa" ou "campo" (campos de jogos), para os textos. */
    public function spotWord(bool $plural = false): string
    {
        $word = $this->category === BusinessCategory::SportsField ? 'campo' : 'mesa';

        return $plural ? $word.'s' : $word;
    }

    /** "Menu" ou "Catálogo", conforme a categoria. */
    public function catalogLabel(): string
    {
        return $this->category?->catalogLabel() ?? 'Catálogo';
    }

    public function catalogItems(): HasMany
    {
        return $this->hasMany(CatalogItem::class)->ordered();
    }

    /** Zonas do modelo Mesa/lugar (Sala, Esplanada, Sala VIP…). */
    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class)->ordered();
    }

    /** Mesas, campos ou salas que se reservam. */
    public function spots(): HasMany
    {
        return $this->hasMany(Spot::class)->ordered();
    }

    /** Tipos de unidade do modelo Quarto (Quarto duplo, Suite, Toyota Hilux…). */
    public function unitTypes(): HasMany
    {
        return $this->hasMany(UnitType::class)->ordered();
    }

    /** Quartos, apartamentos, viaturas ou salões que se reservam por dias. */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class)->ordered();
    }

    public function unitBlocks(): HasMany
    {
        return $this->hasMany(UnitBlock::class);
    }

    /** Link do WhatsApp do negócio, com uma mensagem já escrita. */
    public function whatsappUrl(?string $text = null): ?string
    {
        $number = Phone::e164($this->whatsapp);

        if (! $number) {
            return null;
        }

        $text ??= "Olá! Vi o {$this->name} no AgendaJá.";

        return 'https://wa.me/'.ltrim($number, '+').'?text='.rawurlencode($text);
    }

    /** Link para ligar ao negócio. */
    public function phoneUrl(): ?string
    {
        return $this->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $this->phone) : null;
    }

    // ── Explorar: categoria, localização e disponibilidade ──────────

    /**
     * Negócios que aparecem no Explorar: com categoria, município e, se aceitam
     * marcações, pelo menos um serviço ativo (o modelo Contacto não precisa).
     */
    public function scopeListed(Builder $query): void
    {
        $query->whereNull('suspended_at')->whereNotNull('category')->whereNotNull('municipality')
            ->where(fn (Builder $q) => $q->whereIn('mode', [BusinessMode::Contact, BusinessMode::Table, BusinessMode::Stay])
                ->orWhereHas('services', fn (Builder $s) => $s->where('is_active', true)));
    }

    /** Só negócios que aceitam reservas online. */
    public function scopeTakingBookings(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('mode')->orWhere('mode', BusinessMode::Service)
            ->orWhere(fn (Builder $t) => $t->where('mode', BusinessMode::Table)->where('accepts_reservations', true)
                ->whereHas('spots', fn (Builder $s) => $s->where('is_active', true)))
            ->orWhere(fn (Builder $t) => $t->where('mode', BusinessMode::Stay)->where('accepts_reservations', true)
                ->whereHas('units', fn (Builder $s) => $s->where('is_active', true))));
    }

    /** Regras de validação da categoria e da localização (configuração e definições). */
    public static function profileRules(): array
    {
        return [
            'category' => ['required', Rule::enum(BusinessCategory::class)],
            'mode' => ['nullable', Rule::enum(BusinessMode::class)],
            'category_other' => ['nullable', 'required_if:category,outro', 'string', 'max:40'],
            'municipality' => ['required', Rule::in(config('agendaja.municipalities'))],
            'neighborhood' => ['required', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:160'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ];
    }

    public const PROFILE_ATTRIBUTES = [
        'category' => 'categoria', 'category_other' => 'categoria', 'mode' => 'modelo', 'municipality' => 'município',
        'neighborhood' => 'bairro', 'address' => 'morada', 'landmark' => 'ponto de referência',
    ];

    /** O modelo escolhido, se a categoria o permite; senão, o da categoria. */
    public static function resolveMode(string $category, ?string $mode): BusinessMode
    {
        $cat = BusinessCategory::from($category);
        $wanted = BusinessMode::tryFrom((string) $mode);

        return in_array($wanted, $cat->availableModes(), true) ? $wanted : $cat->defaultMode();
    }

    /** Ainda falta algo para aparecer no Explorar? */
    public function isListed(): bool
    {
        return $this->category && $this->municipality
            && ($this->isContactOnly() || $this->usesTables() || $this->usesStays() || $this->services()->active()->exists());
    }

    /** "Barbearia", ou o texto do dono quando escolheu "Outro". */
    public function categoryLabel(): ?string
    {
        if ($this->category === BusinessCategory::Other) {
            return $this->category_other ?: BusinessCategory::Other->label();
        }

        return $this->category?->label();
    }

    /** "Kilamba, Belas" */
    public function locationLine(): ?string
    {
        return collect([$this->neighborhood, $this->municipality])->filter()->unique()->implode(', ') ?: null;
    }

    public function hasPin(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** Abre o sítio no Google Maps: pelo pino, ou pela morada escrita. */
    public function googleMapsUrl(): ?string
    {
        if ($this->hasPin()) {
            return 'https://www.google.com/maps/search/?api=1&query='.$this->latitude.','.$this->longitude;
        }

        $query = collect([$this->address, $this->neighborhood, $this->municipality])->filter();

        return $query->isEmpty() ? null
            : 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query->push('Luanda')->implode(', '));
    }

    /** Aberto nesse momento (horário semanal, sem dias bloqueados)? */
    public function isOpenAt(CarbonInterface $at): bool
    {
        $time = $at->format('H:i:s');

        $open = $this->workingHours->contains(fn (WorkingHour $h) => (int) $h->weekday === $at->dayOfWeek
            && $h->opens_at <= $time && $h->closes_at > $time);

        return $open && ! $this->blockedPeriods()->where('starts_at', '<=', $at)->where('ends_at', '>', $at)->exists();
    }

    /** Só negócios abertos neste momento. */
    public function scopeOpenAt(Builder $query, CarbonInterface $at): void
    {
        $time = $at->format('H:i:s');

        $query->whereHas('workingHours', fn (Builder $q) => $q->where('weekday', $at->dayOfWeek)
            ->where('opens_at', '<=', $time)->where('closes_at', '>', $time))
            ->whereDoesntHave('blockedPeriods', fn (Builder $q) => $q->where('starts_at', '<=', $at)->where('ends_at', '>', $at));
    }

    /**
     * Próxima hora livre para o serviço mais curto, nos próximos dias.
     * Serve de pista no Explorar; a marcação volta a confirmar tudo.
     */
    public function nextFreeSlot(int $days = 7): ?CarbonImmutable
    {
        if ($this->isContactOnly() || $this->usesStays()) {
            return null;
        }

        // Mesa/lugar: a primeira hora com mesa livre para 2 pessoas.
        if ($this->usesTables()) {
            if (! $this->takesReservations()) {
                return null;
            }

            $tables = new TableAvailability($this);
            [$first, $last] = (new Availability($this))->bookingWindow();

            for ($day = $first, $i = 0; $i < $days && $day->lte($last); $day = $day->addDay(), $i++) {
                if ($slot = $tables->slotsFor($day, 2)->first()) {
                    return $slot;
                }
            }

            return null;
        }

        $duration = $this->services()->active()->min('duration_minutes');

        if (! $duration) {
            return null;
        }

        $availability = new Availability($this);
        [$first, $last] = $availability->bookingWindow();
        $open = $availability->openWeekdays();
        $staff = $this->eligibleStaff();

        for ($day = $first, $i = 0; $i < $days && $day->lte($last); $day = $day->addDay(), $i++) {
            if (in_array($day->dayOfWeek, $open, true)
                && ($slot = $availability->slotsFor($day, (int) $duration, null, $staff)->first())) {
                return $slot;
            }
        }

        return null;
    }

    // ── Domicílio ───────────────────────────────────────────────────

    /** Tem algum serviço ativo que se faz ao domicílio? */
    public function offersHome(): bool
    {
        return $this->services()->active()->atHome()->exists();
    }

    /** Municípios atendidos ao domicílio; sem escolha, todos os da lista. */
    /**
     * Só trabalha ao domicílio (sem espaço físico): tem serviços e todos são «ao domicílio».
     * Usa as contagens do Explorar (services_count, onsite_services_count) quando vêm carregadas.
     */
    public function isHomeOnly(): bool
    {
        if ($this->mode && $this->mode !== BusinessMode::Service) {
            return false;
        }

        if (array_key_exists('onsite_services_count', $this->attributes) && array_key_exists('services_count', $this->attributes)) {
            return $this->services_count > 0 && (int) $this->onsite_services_count === 0;
        }

        return once(fn () => $this->services()->active()->exists()
            && ! $this->services()->active()->whereIn('location', [ServiceLocation::OnSite, ServiceLocation::Both])->exists());
    }

    /** "Belas, Talatona" ou "toda a Luanda" (municípios onde atende ao domicílio). */
    public function homeZonesLine(): string
    {
        return $this->home_zones ? implode(', ', $this->home_zones) : 'toda a Luanda';
    }

    public function homeZones(): array
    {
        return $this->home_zones ?: config('agendaja.municipalities');
    }

    public function servesZone(?string $municipality): bool
    {
        return $municipality !== null && in_array($municipality, $this->homeZones(), true);
    }

    /** Taxa de deslocação (0 = sem taxa). */
    public function homeFee(): float
    {
        return (float) ($this->home_fee ?? 0);
    }

    /** Minutos de deslocação aplicados a uma marcação neste sítio. */
    public function travelMinutesFor(ServiceLocation $place): int
    {
        return $place === ServiceLocation::Home ? (int) $this->home_travel_minutes : 0;
    }

    /** Horário inicial sugerido: seg–sex 08:00–12:00 e 13:00–17:00, sábado 08:00–13:00. */
    public function createDefaultSchedule(): void
    {
        $rows = [];

        // Conforme a categoria: um restaurante não fecha ao almoço, um hotel está sempre aberto.
        foreach (($this->category ?? BusinessCategory::Other)->defaultSchedule() as [$days, $opens, $closes]) {
            foreach ($days as $day) {
                $rows[] = ['weekday' => $day, 'opens_at' => $opens, 'closes_at' => $closes];
            }
        }

        $this->workingHours()->createMany($rows);
    }

    /** Endereços que não podem ser usados como link de negócio. */
    public const RESERVED_SLUGS = [
        'dashboard', 'login', 'register', 'logout', 'settings', 'servicos', 'horarios',
        'negocio', 'marcacoes', 'marcacao', 'admin', 'api', 'up', 'forgot-password',
        'reset-password', 'verify-email', 'confirm-password', 'clientes', 'equipa', 'catalogo', 'mesas', 'quartos', 'reservas', 'termos', 'privacidade', 'reclamacoes', 'avaliacoes', 'trabalhos', 'vitrine', 'promocoes', 'definicoes', 'publicacoes', 'novidades', 'fila', 'admin', 'voz', 'reportar', 'offline', 'sw', 'icons', 'avisos', 'notificacoes', 'push', 'estadias', 'conta', 'explorar', 'livewire', 'flux', 'build', 'storage',
    ];

    /**
     * As regras em frases simples, como o cliente as vê antes de confirmar.
     *
     * @return array<int, array{icon: string, text: string, highlight?: bool}>
     */
    /** Tem os dados para receber o sinal (nome do titular e IBAN ou Multicaixa Express)? */
    public function hasPaymentDetails(): bool
    {
        return filled($this->pay_holder) && (filled($this->pay_iban) || filled($this->pay_express));
    }

    /**
     * Sinal pedido numa marcação deste valor (null = sem sinal). Em percentagem precisa
     * de um valor (numa reserva de mesa não há, por isso só o valor fixo serve).
     */
    public function depositFor(float $total): ?float
    {
        if (! $this->deposit_enabled || (float) $this->deposit_value <= 0 || ! $this->hasPaymentDetails()) {
            return null;
        }

        $amount = $this->deposit_type === 'fixed'
            ? ($total > 0 ? min((float) $this->deposit_value, $total) : (float) $this->deposit_value)
            : round($total * (float) $this->deposit_value / 100);

        return $amount > 0 ? (float) $amount : null;
    }

    /** "2 horas", "1 dia": o prazo para enviar o comprovativo. */
    public function depositHoursText(): string
    {
        $h = (int) $this->deposit_hours;

        return $h % 24 === 0 ? ($h / 24 === 1 ? '1 dia' : ($h / 24).' dias') : ($h === 1 ? '1 hora' : $h.' horas');
    }

    /** Regra do sinal, para mostrar ao cliente antes de confirmar. */
    public function depositRule(float $total): ?array
    {
        $amount = $this->depositFor($total);

        if ($amount === null) {
            return null;
        }

        return ['icon' => 'banknotes', 'highlight' => true, 'text' => 'Sinal de '.format_kz($amount).' para confirmar, por transferência ou Multicaixa Express, até '
            .$this->depositHoursText().' depois de marcar. É descontado no valor final. Se cancelar dentro do prazo, é devolvido; se faltar, o negócio fica com ele.'];
    }

    public function publicRules(?float $bookingTotal = null, bool $reservation = false): array
    {
        $rules = [];

        $rules[] = ['icon' => 'clock', 'text' => match (true) {
            $reservation && $this->tolerance_minutes > 0 => "Tolerância de {$this->tolerance_minutes} min para atrasos. Depois disso, a {$this->spotWord()} pode ser dada a outro cliente.",
            $reservation => "Sem tolerância para atrasos: a {$this->spotWord()} pode ser dada a outro cliente.",
            $this->tolerance_minutes > 0 => "Tolerância de {$this->tolerance_minutes} min para atrasos. Atrasos podem encurtar o atendimento.",
            default => 'Sem tolerância para atrasos. Atrasos podem encurtar o atendimento.',
        }];

        // A multa por atraso é uma percentagem do serviço; numa reserva não há valor.
        if (! $reservation && $this->late_fee_enabled && $this->late_fee_value) {
            $fee = $this->late_fee_type === LateFeeType::Percent
                ? rtrim(rtrim(number_format((float) $this->late_fee_value, 2, ',', ''), '0'), ',').'% do valor'
                : format_kz($this->late_fee_value);

            if ($bookingTotal !== null && $this->late_fee_type === LateFeeType::Percent) {
                $fee .= ' ('.format_kz(round($bookingTotal * (float) $this->late_fee_value / 100, 2)).')';
            }

            $rules[] = ['icon' => 'exclamation-triangle', 'highlight' => true,
                'text' => "Atrasos superiores a {$this->tolerance_minutes} min têm multa de {$fee}."];
        }

        $deadline = $this->cancel_deadline_minutes;
        $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);

        $can = $reservation ? 'Pode cancelar' : 'Pode cancelar ou remarcar';

        $rules[] = ['icon' => 'x-circle', 'text' => match (true) {
            $deadline === 0 => "{$can} a qualquer momento.",
            $deadline % 1440 === 0 => "{$can} até ".$plural($deadline / 1440, 'dia', 'dias').' antes.',
            $deadline % 60 === 0 => "{$can} até ".$plural($deadline / 60, 'hora', 'horas').' antes.',
            default => "{$can} até {$deadline} min antes.",
        }];

        $rules[] = ['icon' => 'user-minus', 'text' => "Após {$this->no_show_block_threshold} faltas sem aviso, deixa de poder ".($reservation ? 'reservar' : 'marcar').' online.'];
        $rules[] = ['icon' => 'banknotes', 'text' => $reservation ? 'Paga o que consumir, no local.' : 'O pagamento é feito no local, depois do atendimento.'];

        if ($deposit = $this->depositRule((float) $bookingTotal)) {
            $rules[] = $deposit;
        }

        return $rules;
    }

    /**
     * Regras de uma estadia (modelo Quarto), para a página pública e os emails.
     *
     * @return list<array{icon: string, text: string, highlight?: bool}>
     */
    public function stayRules(?float $total = null, string $period = 'day'): array
    {
        $w = $this->stayWords();
        $in = substr((string) $this->checkin_time, 0, 5) ?: '14:00';
        $out = substr((string) $this->checkout_time, 0, 5) ?: '12:00';
        $days = (int) $this->stay_cancel_days;
        $car = $this->category === BusinessCategory::CarRental;

        $rules = [
            ['icon' => 'clock', 'text' => match (true) {
                $period === 'hour' => 'Chegue à hora marcada: o aluguer acaba à hora escolhida.',
                $car => "Levantamento a partir das {$in}; devolução até às {$out}.",
                default => "Entrada a partir das {$in}; saída até às {$out}.",
            }],
        ];

        if ($period === 'hour' && $this->min_hours > 1) {
            $rules[] = ['icon' => 'clock', 'text' => "Mínimo de {$this->min_hours} horas."];
        }

        if ($period === 'day' && $this->min_nights > 1) {
            $rules[] = ['icon' => 'moon', 'text' => "Mínimo de {$this->min_nights} {$w['pers']}."];
        }

        $rules[] = ['icon' => 'x-circle', 'text' => $days === 0
            ? 'Pode cancelar online até ao dia da '.mb_strtolower($w['in']).'.'
            : 'Pode cancelar online até '.$days.' '.($days === 1 ? 'dia' : 'dias').' antes da '.mb_strtolower($w['in']).'.'];
        $rules[] = ['icon' => 'user-minus', 'text' => 'Se não aparecer no primeiro dia, a reserva pode ser cancelada e conta como falta. Após '.$this->no_show_block_threshold.' faltas, deixa de poder reservar online.'];
        $rules[] = ['icon' => 'banknotes', 'highlight' => $total !== null,
            'text' => ($total !== null ? 'Paga no local, '.($car ? 'no levantamento' : 'à chegada').': '.format_kz($total).'.' : 'O pagamento é feito no local, '.($car ? 'no levantamento' : 'à chegada').'.')];

        if ($deposit = $this->depositRule((float) $total)) {
            $rules[] = $deposit;
        }

        return $rules;
    }

    /** Multa sugerida para um atraso, ou 0 se não se aplica. */
    public function lateFeeFor(int $lateMinutes, float $bookingTotal): float
    {
        if (! $this->late_fee_enabled || $lateMinutes <= $this->tolerance_minutes || ! $this->late_fee_value) {
            return 0.0;
        }

        return match ($this->late_fee_type) {
            LateFeeType::Fixed => (float) $this->late_fee_value,
            LateFeeType::Percent => round($bookingTotal * (float) $this->late_fee_value / 100, 2),
            default => 0.0,
        };
    }
}

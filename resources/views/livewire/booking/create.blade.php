<?php

use App\Actions\CreateBooking;
use App\Actions\CreateReservation;
use App\Actions\CreateStay;
use App\Services\StayAvailability;
use App\Services\TableAvailability;
use App\Actions\PhoneSignIn;
use App\Enums\ServiceLocation;
use App\Models\ClientAddress;
use App\Models\WaitlistEntry;
use Illuminate\Validation\Rule;
use App\Models\Business;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use App\Support\Funnel;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public')] class extends Component {
    public Business $business;

    public int $step = 1;

    /** Até que passo esta visita já chegou (para o funil do admin; cada passo conta uma vez). */
    #[Locked]
    public int $funnelReached = 0;

    /** @var array<int> */
    public array $selected = [];

    /** Profissional escolhido; null = "Qualquer disponível". */
    public ?int $staffId = null;

    public ?string $date = null;
    public ?string $time = null;

    /** Vaga de última hora vinda das novidades (?novidade=ID). */
    public ?int $dealId = null;

    // Reserva de mesa/lugar (modelo Mesa/lugar)
    public int $party = 2;
    public ?int $zoneId = null;

    // Estadia (modelo Quarto): datas, hóspedes e tipo
    public string $stayIn = '';
    public string $stayOut = '';
    public int $guests = 2;
    public ?int $unitTypeId = null;
    public string $rentPeriod = 'day';
    public int $rentQty = 1;
    public string $rentTime = '';

    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $notes = '';

    /** Marcar em grupo: quantas pessoas (cada uma com um profissional, à mesma hora) e os nomes dos acompanhantes. */
    public int $people = 1;
    public array $guestNames = [];
    public bool $accept = false;

    // Conta Cliente (a marcação online exige conta): por defeito só com o telefone e um
    // código por SMS/WhatsApp; quem preferir cria conta com email ou entra com a que já tem.
    public string $authMode = 'phone';
    public string $phoneCode = '';
    public bool $codeSent = false;
    public string $password = '';
    public string $loginEmail = '';
    public string $loginPassword = '';

    // Onde: no estabelecimento ou ao domicílio (com a morada do cliente).
    public string $place = 'on_site';
    public ?int $addressId = null;
    public string $home_municipality = '';
    public string $home_neighborhood = '';
    public string $home_address = '';
    public string $home_landmark = '';
    public bool $saveAddress = true;

    // «Avisa-me se abrir vaga» (App\Models\WaitlistEntry)
    public bool $waitOpen = false;
    public string $waitPeriod = 'any';

    public function mount(Business $business): void
    {
        // Negócio suspenso pelo administrador: a página não existe para o público.
        abort_if($business->suspended_at && auth()->id() !== $business->user_id && ! auth()->user()?->is_admin, 404);

        \App\Support\Seo::set($business->shareDescription(), $business->shareImage(), 'business.business', $business->suspended_at === null,
            title: $business->name, schema: $business->schemaOrg());

        $this->business = $business;
        $this->fillFromAccount();
        $this->addressId = auth()->user()?->isClient() ? auth()->user()->addresses()->value('id') : null;

        // "Marcar de novo" e favoritos: serviços já escolhidos (?servicos=1,2).
        $ids = collect(explode(',', (string) request('servicos')))->map(fn ($id) => (int) $id)->filter()->all();
        $this->selected = $this->services->whereIn('id', $ids)->pluck('id')->values()->all();
        $this->syncPlace();

        // Vaga de última hora (?novidade=ID): o serviço, o profissional, o dia e a hora já escolhidos.
        if (($dealId = (int) request('novidade')) && ($deal = $this->business->deals()->active()->where('kind', 'slot')->find($dealId))
            && $this->services->contains('id', $deal->service_id)) {
            $this->dealId = $deal->id;
            $this->selected = [$deal->service_id];
            $this->staffId = $deal->staff_member_id;
            $this->date = $deal->starts_at->toDateString();
            $this->time = $deal->starts_at->format('H:i');
            $this->syncPlace();
        }

        // «Quero este» no feed de trabalhos: o profissional que o fez (?com=3), se fizer esses serviços.
        if ($this->selected !== [] && ($with = (int) request('com')) && $this->staffOptions->contains('id', $with)) {
            $this->staffId = $with;
        }

        if ($this->staying) {
            $this->stayIn = today()->toDateString();
            $this->stayOut = $this->defaultOut($this->stayIn);
            $periods = $this->business->rentPeriods();
            $this->setPeriod(in_array('day', $periods, true) ? 'day' : $periods[0]);

            // «Quero reservar» na Vitrine: o quarto ou viatura da foto (?tipo=2).
            if (($type = (int) request('tipo')) && $this->business->unitTypes()->where('is_active', true)->whereKey($type)->exists()) {
                $this->unitTypeId = $type;
            }
        }

        $this->restoreDraft();

        // Vindo do aviso «Abriu vaga» (?dia=…&servicos=… ou &pessoas=…): já no dia certo.
        $day = (string) request('dia');
        if ($this->step === 1 && ! $this->staying && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && collect($this->days)->contains(fn ($d) => $d['date'] === $day && $d['open'])) {
            if ($this->reserving && ($people = (int) request('pessoas')) > 0) {
                $this->setParty($people);
            }

            if ($this->reserving || $this->selected !== []) {
                $this->goToSchedule();

                if ($this->step === 2) {
                    $this->date = $day;
                    $this->time = null;
                    unset($this->availableTimes);
                }
            }
        }
    }

    // ── Entrar com Google a meio da marcação ────────────────────────

    /** Guarda o que escolheu, vai ao Google e volta ao último passo. */
    public function continueWithGoogle()
    {
        session()->put('booking_draft', [
            'business_id' => $this->business->id,
            'selected' => $this->selected,
            'staffId' => $this->staffId,
            'date' => $this->date,
            'time' => $this->time,
            'place' => $this->place,
            'notes' => $this->notes,
            'party' => $this->party,
            'zoneId' => $this->zoneId,
            'stayIn' => $this->stayIn,
            'stayOut' => $this->stayOut,
            'guests' => $this->guests,
            'unitTypeId' => $this->unitTypeId,
            'rentPeriod' => $this->rentPeriod,
            'rentQty' => $this->rentQty,
            'rentTime' => $this->rentTime,
        ]);
        session()->put('url.intended', url($this->business->slug));

        return redirect()->route('auth.google', ['tipo' => 'client']);
    }

    /** De volta do Google: repõe a escolha e abre o último passo (se o horário ainda estiver livre). */
    private function restoreDraft(): void
    {
        $draft = session()->pull('booking_draft');

        if (! is_array($draft) || ($draft['business_id'] ?? null) !== $this->business->id) {
            return;
        }

        if ($this->staying) {
            $this->notes = (string) ($draft['notes'] ?? '');
            $this->stayIn = (string) ($draft['stayIn'] ?? $this->stayIn);
            $this->stayOut = (string) ($draft['stayOut'] ?? $this->stayOut);
            $this->guests = max(1, (int) ($draft['guests'] ?? 2));

            if (in_array($draft['rentPeriod'] ?? null, $this->business->rentPeriods(), true)) {
                $this->rentPeriod = $draft['rentPeriod'];
                $this->rentQty = max(1, (int) ($draft['rentQty'] ?? 1));
                $this->rentTime = (string) ($draft['rentTime'] ?? '');
            }

            unset($this->stayQuote, $this->stayOptions, $this->hourStarts);

            if ($this->stayQuote) {
                $this->step = 2;
                $option = $this->stayOptions->first(fn ($o) => $o['type']->id === ($draft['unitTypeId'] ?? null) && $o['free'] > 0);

                if ($option) {
                    $this->unitTypeId = $option['type']->id;
                    $this->step = 3;
                }
            }

            return;
        }

        if ($this->reserving) {
            $this->notes = (string) ($draft['notes'] ?? '');
            $this->setParty((int) ($draft['party'] ?? 2));
            $this->zoneId = $this->zoneOptions->contains('id', $draft['zoneId'] ?? null) ? $draft['zoneId'] : null;
            $this->date = $draft['date'] ?? null;
            $this->step = 2;
            unset($this->availableTimes);

            if ($this->date && in_array($draft['time'] ?? null, collect($this->availableTimes)->flatten()->all(), true)) {
                $this->time = $draft['time'];
                $this->step = 3;
            } else {
                $this->selectFirstAvailableDay();
            }

            return;
        }

        $this->selected = $this->services->whereIn('id', (array) ($draft['selected'] ?? []))->pluck('id')->values()->all();
        $this->notes = (string) ($draft['notes'] ?? '');
        $this->syncPlace();

        if (in_array($draft['place'] ?? null, array_map(fn (ServiceLocation $p) => $p->value, $this->placeOptions), true)) {
            $this->place = $draft['place'];
            unset($this->isHome, $this->travelFee, $this->total);
        }

        if (! $this->chosen->count() || $this->staffOptions->isEmpty()) {
            return;
        }

        $this->staffId = $this->staffOptions->contains('id', $draft['staffId'] ?? null) ? $draft['staffId'] : null;
        $this->date = $draft['date'] ?? null;
        $this->step = 2;
        unset($this->chosenStaff, $this->availableTimes);

        if ($this->date && in_array($draft['time'] ?? null, collect($this->availableTimes)->flatten()->all(), true)) {
            $this->time = $draft['time'];
            $this->step = 3;
        } elseif (! $this->date || empty($this->availableTimes)) {
            $this->selectFirstAvailableDay();
        }
    }

    /** Preenche os dados com os da conta Cliente com sessão iniciada. */
    private function fillFromAccount(): void
    {
        $user = auth()->user();

        if ($user?->isClient()) {
            $this->name = $user->name;
            $this->phone = (string) $user->phone;
            $this->email = (string) $user->email;
        }
    }

    // ── Entrar com o telefone ───────────────────────────────────────

    public function sendPhoneCode(PhoneSignIn $signIn): void
    {
        $this->resetErrorBag(['phone', 'phoneCode']);
        $signIn->sendCode($this->phone, 'phone');
        $this->codeSent = true;
        $this->track('code_sent');
        $this->phoneCode = '';
    }

    /** Mudou o número depois de pedir o código: tem de pedir outro. */
    public function updatedPhone(): void
    {
        $this->codeSent = false;
        $this->phoneCode = '';
    }

    private function phoneClient(): void
    {
        $this->resetErrorBag(['phone', 'phoneCode', 'name']);
        $this->validate(['name' => ['required', 'string', 'max:80']], [], ['name' => 'nome']);

        if (! $this->codeSent) {
            $this->addError('phone', 'Peça o código e escreva-o abaixo para confirmar o número.');

            return;
        }

        $user = app(PhoneSignIn::class)->signIn($this->phone, $this->phoneCode, $this->name, 'phoneCode', 'name');

        Auth::login($user, remember: true);
        session()->regenerate();
        $this->track('code_ok');
    }

    // ── Favoritos (só contas Cliente) ───────────────────────────────

    #[Computed]
    public function favoriteIds(): array
    {
        $user = auth()->user();

        if (! $user?->isClient()) {
            return [];
        }

        return $user->favorites()->where('business_id', $this->business->id)->get()
            ->map(fn ($f) => $f->service_id ?? 'business')->all();
    }

    public function toggleFavorite(?int $serviceId = null): void
    {
        $user = auth()->user();

        if (! $user?->isClient()) {
            return;
        }

        if ($serviceId && ! $this->services->contains('id', $serviceId)) {
            return;
        }

        $favorite = $user->favorites()->where('business_id', $this->business->id)->where('service_id', $serviceId)->first();
        if ($favorite) {
            $favorite->delete();
        } else {
            $user->favorites()->create(['business_id' => $this->business->id, 'service_id' => $serviceId]);

            if (! $serviceId) {
                \App\Support\Alerts::followed($user, $this->business);
            }
        }

        unset($this->favoriteIds);
    }

    public function rendering($view): void
    {
        // Funil: conta cada passo a que a visita chega (uma vez só).
        if ($this->step > $this->funnelReached && $this->funnelModel()) {
            foreach (range($this->funnelReached + 1, $this->step) as $n) {
                $this->track([1 => 'opened', 2 => 'step2', 3 => 'step3'][$n]);
            }
            $this->funnelReached = $this->step;
        }

        $view->title($this->business->name.match (true) {
            $this->reserving, $this->staying => ' · Reservar',
            $this->business->isContactOnly() || $this->business->usesTables() || $this->business->usesStays() => '',
            default => ' · Marcar',
        });
    }

    // ── Funil (onde as pessoas desistem; sem dados pessoais) ────────

    /** O modelo da marcação nesta página, ou null se a página só mostra o contacto. */
    private function funnelModel(): ?string
    {
        $b = $this->business;

        if ($b->isContactOnly() || ($b->usesTables() && ! $this->reserving) || ($b->usesStays() && ! $this->staying)) {
            return null;
        }

        return $this->staying ? 'stay' : ($this->reserving ? 'table' : 'service');
    }

    private function track(string $step): void
    {
        if ($model = $this->funnelModel()) {
            Funnel::hit($step, $this->business, $model);
        }
    }

    // ── Reserva de mesa/lugar ───────────────────────────────────────

    /** Modelo Mesa/lugar com reservas ligadas e pelo menos uma mesa que se pode reservar online. */
    #[Computed]
    public function reserving(): bool
    {
        return $this->business->takesReservations()
            && $this->business->spots()->active()->whereHas('zone', fn ($q) => $q->where('accepts_online', true))->exists();
    }

    /** Zonas onde há lugar para o grupo. */
    #[Computed]
    public function zoneOptions()
    {
        return (new TableAvailability($this->business))->candidateSpots($this->party)
            ->pluck('zone')->unique('id')->sortBy(fn ($z) => [$z->position, $z->id])->values();
    }

    #[Computed]
    public function chosenZone()
    {
        return $this->zoneId ? $this->zoneOptions->firstWhere('id', $this->zoneId) : null;
    }

    public function setParty(int $people): void
    {
        $this->party = max(1, min($people, (int) $this->business->max_party_online));
        $this->time = null;
        unset($this->zoneOptions, $this->chosenZone, $this->availableTimes);

        if ($this->zoneId && ! $this->zoneOptions->contains('id', $this->zoneId)) {
            $this->zoneId = null;
            unset($this->chosenZone);
        }
    }

    public function selectZone(?int $id): void
    {
        $this->zoneId = $id && $this->zoneOptions->contains('id', $id) ? $id : null;
        $this->time = null;
        unset($this->chosenZone, $this->availableTimes);
    }

    // ── Estadia (modelo Quarto) ─────────────────────────────────────

    /** Modelo Quarto com reservas ligadas e pelo menos uma unidade à mostra. */
    #[Computed]
    public function staying(): bool
    {
        return $this->business->takesStays()
            && $this->business->units()->active()->whereHas('type', fn ($q) => $q->where('is_active', true))->exists();
    }

    /** O pedido escolhido (por horas, dias ou meses), sem validar; null sem datas. */
    private function rawQuote(): ?array
    {
        if (! strtotime($this->stayIn) || ($this->rentPeriod === 'day' && ! strtotime($this->stayOut))) {
            return null;
        }

        return (new StayAvailability($this->business))->quote(
            $this->rentPeriod,
            CarbonImmutable::parse($this->stayIn),
            $this->rentPeriod === 'day' ? CarbonImmutable::parse($this->stayOut) : null,
            $this->rentQty,
            $this->rentTime ?: null,
        );
    }

    /** O pedido, se cumpre as regras; senão null. */
    #[Computed]
    public function stayQuote(): ?array
    {
        return $this->stayDatesError === null ? $this->rawQuote() : null;
    }

    /** O erro do que foi escolhido, para mostrar logo. */
    #[Computed]
    public function stayDatesError(): ?string
    {
        $quote = $this->rawQuote();

        if (! $quote) {
            return $this->rentPeriod === 'day' ? 'Escolha as datas.' : 'Escolha o dia.';
        }

        if ($this->rentPeriod === 'hour' && $this->rentTime === '') {
            return 'Escolha a hora de início.';
        }

        try {
            (new StayAvailability($this->business))->check($quote);
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }

        return null;
    }

    /** Horas a que pode começar o aluguer à hora, no dia escolhido. */
    #[Computed]
    public function hourStarts(): array
    {
        return $this->rentPeriod === 'hour' && strtotime($this->stayIn)
            ? (new StayAvailability($this->business))->hourStarts(CarbonImmutable::parse($this->stayIn), $this->rentQty)
            : [];
    }

    /** "9 dez – 12 dez" ou "10 dez · 14:00 – 17:00". */
    #[Computed]
    public function stayLabel(): string
    {
        $quote = $this->stayQuote;

        if (! $quote) {
            return '';
        }

        if ($quote['period'] === 'hour') {
            return $quote['startsAt']->translatedFormat('D, j M').' · '.$quote['startsAt']->format('H:i').' – '.$quote['endsAt']->format('H:i');
        }

        $last = $quote['period'] === 'day' && $this->business->chargesPerDay() ? $quote['to']->subDay() : $quote['to'];

        return $quote['from']->translatedFormat('D, j M').' – '.$last->translatedFormat('D, j M');
    }

    /** "3 horas", "2 noites", "3 meses". */
    #[Computed]
    public function stayAmount(): string
    {
        $n = $this->stayQuote['qty'] ?? 0;
        $w = $this->business->stayWords();

        return $n.' '.match ($this->rentPeriod) {
            'hour' => $n === 1 ? 'hora' : 'horas',
            'month' => $n === 1 ? 'mês' : 'meses',
            default => $n === 1 ? $w['per'] : $w['pers'],
        };
    }

    #[Computed]
    public function stayOptions()
    {
        return $this->stayQuote
            ? (new StayAvailability($this->business))->options($this->stayQuote, $this->guests)
            : collect();
    }

    /** Escolher como alugar: hour, day ou month. */
    public function setPeriod(string $period): void
    {
        if (! in_array($period, $this->business->rentPeriods(), true)) {
            return;
        }

        $this->rentPeriod = $period;
        $this->rentQty = $period === 'hour' ? max(1, (int) $this->business->min_hours) : 1;
        $this->rentTime = '';
        $this->resetStayChoice();
    }

    /** Quantas horas ou meses. */
    public function setQty(int $qty): void
    {
        $max = $this->rentPeriod === 'hour' ? StayAvailability::MAX_HOURS : StayAvailability::MAX_MONTHS;
        $min = $this->rentPeriod === 'hour' ? max(1, (int) $this->business->min_hours) : 1;
        $this->rentQty = max($min, min($qty, $max));
        $this->keepTimeIfPossible();
        $this->resetStayChoice();
    }

    public function setTime(string $time): void
    {
        $this->rentTime = in_array($time, $this->hourStarts, true) ? $time : '';
        $this->resetStayChoice();
    }

    /** Mudou o dia ou as horas: a hora escolhida pode já não servir. */
    private function keepTimeIfPossible(): void
    {
        unset($this->hourStarts);

        if ($this->rentTime !== '' && ! in_array($this->rentTime, $this->hourStarts, true)) {
            $this->rentTime = '';
        }
    }

    #[Computed]
    public function chosenStay(): ?array
    {
        return $this->unitTypeId ? $this->stayOptions->first(fn ($o) => $o['type']->id === $this->unitTypeId) : null;
    }

    #[Computed]
    public function maxGuests(): int
    {
        return (int) $this->business->unitTypes()->active()->max('max_guests') ?: 1;
    }

    /** Saída por defeito: a estadia mínima depois da entrada (por dia: o próprio dia). */
    private function defaultOut(string $in): string
    {
        $nights = max(1, (int) $this->business->min_nights);

        return CarbonImmutable::parse($in)->addDays($this->business->chargesPerDay() ? $nights - 1 : $nights)->toDateString();
    }

    public function updatedStayIn(): void
    {
        // A saída tem de ficar depois da entrada.
        if (strtotime($this->stayIn) && (! strtotime($this->stayOut) || $this->stayOut <= $this->stayIn)) {
            $this->stayOut = $this->defaultOut($this->stayIn);
        }

        $this->keepTimeIfPossible();
        $this->resetStayChoice();
    }

    public function updatedStayOut(): void
    {
        $this->resetStayChoice();
    }

    public function setGuests(int $guests): void
    {
        $this->guests = max(1, min($guests, $this->maxGuests));
        $this->resetStayChoice();
    }

    public function selectUnitType(int $id): void
    {
        $option = $this->stayOptions->first(fn ($o) => $o['type']->id === $id);

        if ($option && $option['free'] > 0) {
            $this->unitTypeId = $id;
            $this->resetErrorBag('unitType');
            unset($this->chosenStay);
        }
    }

    private function resetStayChoice(): void
    {
        $this->unitTypeId = null;
        $this->resetErrorBag(['dates', 'unitType']);
        unset($this->stayQuote, $this->stayDatesError, $this->stayOptions, $this->chosenStay, $this->stayLabel, $this->stayAmount);
    }

    // ── Dados calculados ────────────────────────────────────────────

    #[Computed]
    public function services()
    {
        return $this->business->services()->active()->orderBy('name')->get();
    }

    #[Computed]
    public function chosen()
    {
        return $this->services->whereIn('id', $this->selected)->values();
    }

    #[Computed]
    public function duration(): int
    {
        return (int) $this->chosen->sum('duration_minutes');
    }

    #[Computed]
    public function total(): float
    {
        return (float) $this->chosen->sum('price') * max(1, $this->people) + $this->travelFee - $this->dealDiscount - ($this->promo['discount'] ?? 0);
    }

    /**
     * A promoção que vai valer, para mostrar no resumo (o valor final calcula-se ao confirmar).
     * Sem sessão, conta como primeira visita.
     *
     * @return array{promotion: \App\Models\Promotion, discount: float}|null
     */
    #[Computed]
    public function promo(): ?array
    {
        $user = auth()->user()?->isClient() ? auth()->user() : null;
        $customer = $user?->phone ? $this->business->customers()->where('phone', $user->phone)->first() : null;

        if ($this->staying) {
            $quote = $this->stayQuote;
            $stay = $this->chosenStay;

            return $quote && $stay ? \App\Support\Promotions::best($this->business, $customer, $user, $quote['startsAt'], null, (float) $stay['total']) : null;
        }

        if ($this->dealDiscount > 0 || $this->chosen->isEmpty()) {
            return null;
        }

        $at = $this->date && $this->time ? CarbonImmutable::parse("{$this->date} {$this->time}") : null;

        return $at ? \App\Support\Promotions::best($this->business, $customer, $user, $at, $this->chosen) : null;
    }

    /** A vaga de última hora (se ainda está ativa). */
    #[Computed]
    public function deal(): ?\App\Models\Deal
    {
        return $this->dealId ? $this->business->deals()->active()->with(['service', 'staffMember'])->find($this->dealId) : null;
    }

    /** Desconto da vaga, se a escolha for a da vaga (o serviço, o dia e a hora). */
    #[Computed]
    public function dealDiscount(): float
    {
        $deal = $this->deal;

        if (! $deal || ! $this->date || ! $this->time
            || ! \App\Actions\PublishDeal::appliesTo($deal, $this->business, $this->selected, CarbonImmutable::parse("{$this->date} {$this->time}"))) {
            return 0.0;
        }

        return round((float) $deal->service->price * (int) $deal->discount_percent / 100, 2);
    }

    /** Onde se podem fazer os serviços escolhidos, juntos. */
    #[Computed]
    public function placeOptions(): array
    {
        return ServiceLocation::common($this->chosen->pluck('location'));
    }

    #[Computed]
    public function isHome(): bool
    {
        return $this->place === ServiceLocation::Home->value;
    }

    #[Computed]
    public function travelFee(): float
    {
        return $this->isHome ? $this->business->homeFee() : 0.0;
    }

    #[Computed]
    public function savedAddresses()
    {
        return auth()->user()?->isClient() ? auth()->user()->addresses()->get() : collect();
    }

    /** Com os serviços escolhidos, fica o único sítio possível, ou mantém-se a escolha. */
    private function syncPlace(): void
    {
        unset($this->chosen, $this->placeOptions, $this->isHome, $this->travelFee, $this->dealDiscount, $this->total);
        unset($this->maxPeople);

        if ($this->people > $this->maxPeople) {
            $this->people = 1;
            $this->guestNames = [];
        }
        $options = array_map(fn (ServiceLocation $p) => $p->value, $this->placeOptions);

        if (count($options) === 1) {
            $this->place = $options[0];
        } elseif (count($options) === 2 && ! in_array($this->place, $options, true)) {
            $this->place = ServiceLocation::OnSite->value;
        }

        unset($this->isHome, $this->travelFee, $this->total);
    }

    public function selectPlace(string $place): void
    {
        if (in_array(ServiceLocation::tryFrom($place), $this->placeOptions, true)) {
            $this->place = $place;
            $this->time = null;
            unset($this->isHome, $this->travelFee, $this->total, $this->availableTimes);
        }
    }

    /** Profissionais que fazem todos os serviços escolhidos. */
    #[Computed]
    public function staffOptions()
    {
        return $this->business->eligibleStaff($this->selected);
    }

    /** Até quantas pessoas se pode marcar juntas (uma por profissional, máx. 4). */
    #[Computed]
    public function maxPeople(): int
    {
        if ($this->reserving || $this->staying || $this->isHome) {
            return 1;
        }

        return min(\App\Actions\CreateBooking::MAX_PEOPLE, $this->staffOptions->count());
    }

    public function setPeople(int $n): void
    {
        $this->people = max(1, min($this->maxPeople, $n));
        $this->guestNames = array_slice(array_pad($this->guestNames, $this->people - 1, ''), 0, $this->people - 1);

        if ($this->people > 1) {
            $this->staffId = null;
        }

        $this->time = null;
        unset($this->chosenStaff, $this->availableTimes, $this->total);

        if (empty($this->availableTimes)) {
            $this->selectFirstAvailableDay();
        }
    }

    #[Computed]
    public function chosenStaff()
    {
        return $this->staffId ? $this->staffOptions->firstWhere('id', $this->staffId) : null;
    }

    /** Dias que se podem escolher, com indicação de aberto/fechado. */
    #[Computed]
    public function days(): array
    {
        $availability = new Availability($this->business);
        [$first, $last] = $availability->bookingWindow();
        $open = $availability->openWeekdays();
        $days = [];

        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            $days[] = ['date' => $d->toDateString(), 'day' => $d, 'open' => in_array($d->dayOfWeek, $open, true)];
        }

        return $days;
    }

    /** Horários livres do dia escolhido, agrupados por manhã/tarde/noite. */
    #[Computed]
    public function availableTimes(): array
    {
        if ($this->date && $this->reserving) {
            return (new TableAvailability($this->business))
                ->slotsFor(CarbonImmutable::parse($this->date), $this->party, $this->zoneId)
                ->groupBy(fn ($slot) => match (true) {
                    $slot->hour < 12 => 'Manhã',
                    $slot->hour < 18 => 'Tarde',
                    default => 'Noite',
                })
                ->map(fn ($group) => $group->map->format('H:i')->all())
                ->all();
        }

        if (! $this->date || ! $this->duration) {
            return [];
        }

        $staff = $this->chosenStaff ? [$this->chosenStaff] : $this->staffOptions;
        $availability = (new Availability($this->business))
            ->withTravel($this->business->travelMinutesFor(ServiceLocation::from($this->place)));

        return $availability
            ->slotsFor(CarbonImmutable::parse($this->date), $this->duration, staff: $staff)
            // Em grupo: só as horas com um profissional livre para cada pessoa.
            ->when($this->people > 1, fn ($slots) => $slots->filter(fn ($slot) => $availability->freeStaffAt($slot, $this->duration, $staff)->count() >= $this->people))
            ->groupBy(fn ($slot) => match (true) {
                $slot->hour < 12 => 'Manhã',
                $slot->hour < 18 => 'Tarde',
                default => 'Noite',
            })
            ->map(fn ($group) => $group->map->format('H:i')->all())
            ->all();
    }

    // ── Ações ───────────────────────────────────────────────────────

    public function toggleService(int $id): void
    {
        $this->selected = in_array($id, $this->selected, true)
            ? array_values(array_diff($this->selected, [$id]))
            : [...$this->selected, $id];

        // Mudou a duração: o horário escolhido pode já não servir.
        $this->time = null;
        unset($this->staffOptions, $this->chosenStaff, $this->availableTimes);
        $this->syncPlace();

        // O profissional escolhido pode não fazer o novo serviço.
        if ($this->staffId && ! $this->chosenStaff) {
            $this->staffId = null;
        }
    }

    public function selectStaff(?int $id): void
    {
        $this->staffId = $id && $this->staffOptions->contains('id', $id) ? $id : null;
        $this->time = null;
        unset($this->chosenStaff, $this->availableTimes);

        if (empty($this->availableTimes)) {
            $this->selectFirstAvailableDay();
        }
    }

    public function goToSchedule(): void
    {
        if ($this->staying) {
            if ($error = $this->stayDatesError) {
                $this->addError('dates', $error);

                return;
            }

            $this->step = 2;

            return;
        }

        if ($this->reserving) {
            if ($this->zoneOptions->isEmpty()) {
                $this->addError('party', 'Não há '.$this->business->spotWord(plural: true).' para '.$this->party.' pessoas. Fale com o negócio por WhatsApp ou chamada.');

                return;
            }

            $this->step = 2;

            if (! $this->date || empty($this->availableTimes)) {
                $this->selectFirstAvailableDay();
            }

            return;
        }

        if (! $this->chosen->count()) {
            $this->addError('services', 'Escolha pelo menos um serviço.');

            return;
        }

        if ($this->placeOptions === []) {
            $this->addError('location', 'Estes serviços não se podem marcar juntos: uns são só no estabelecimento e outros só ao domicílio.');

            return;
        }

        if ($this->staffOptions->isEmpty()) {
            $this->addError('services', 'Nenhum profissional faz todos estes serviços juntos. Marque-os em separado.');

            return;
        }

        $this->step = 2;

        if (! $this->date || empty($this->availableTimes)) {
            $this->selectFirstAvailableDay();
        }
    }

    public function selectDate(string $date): void
    {
        $this->date = $date;
        $this->time = null;
        $this->waitOpen = false;
        unset($this->waitEntry);
    }

    // ── «Avisa-me se abrir vaga» ────────────────────────────────────

    /** Pode pedir aviso neste dia? (serviços para 1 pessoa, ou mesa; não nas estadias) */
    #[Computed]
    public function canWait(): bool
    {
        return $this->date !== null && ! $this->staying && $this->people === 1 && $this->place === 'on_site'
            && ($this->reserving || $this->selected !== []);
    }

    /**
     * Partes do dia em que se pode pedir aviso: o negócio está aberto e já não há
     * horas livres (se há, marca-se já). Com o dia todo cheio, também «Qualquer hora».
     *
     * @return list<string>
     */
    #[Computed]
    public function waitPeriods(): array
    {
        if (! $this->canWait) {
            return [];
        }

        $day = CarbonImmutable::parse($this->date);
        $open = $this->business->workingHours()->where('weekday', $day->dayOfWeek)->get()
            ->map(fn ($h) => [(int) substr($h->opens_at, 0, 2), (int) ceil(((int) substr($h->closes_at, 0, 2) * 60 + (int) substr($h->closes_at, 3, 2)) / 60)]);
        $free = collect($this->availableTimes)->flatten()->map(fn ($t) => (int) substr($t, 0, 2));

        return collect(WaitlistEntry::PERIODS)
            ->filter(fn ($p, $key) => $key !== 'any' || $free->isEmpty())
            ->filter(fn ($p) => $open->contains(fn ($h) => $h[0] < $p[2] && $h[1] > $p[1]))
            ->reject(fn ($p) => $free->contains(fn ($h) => $h >= $p[1] && $h < $p[2]))
            ->keys()->values()->all();
    }

    /** O aviso que este cliente já pediu para este dia (se houver). */
    #[Computed]
    public function waitEntry(): ?WaitlistEntry
    {
        $user = auth()->user();

        return $user && $this->date
            ? WaitlistEntry::where('user_id', $user->id)->where('business_id', $this->business->id)->whereDate('date', $this->date)->waiting()->first()
            : null;
    }

    public function openWait()
    {
        // Sem conta não há para onde avisar: entra e volta a esta página.
        if (! auth()->check()) {
            session()->put('url.intended', route('booking.public', array_filter([
                'business' => $this->business->slug, 'dia' => $this->date,
                'servicos' => $this->selected ? implode(',', $this->selected) : null, 'pessoas' => $this->reserving ? $this->party : null,
            ])));

            return $this->redirectRoute('login');
        }

        $this->waitPeriod = $this->waitPeriods[0] ?? 'any';
        $this->waitOpen = true;
    }

    public function joinWaitlist(): void
    {
        $user = auth()->user();

        if (! $user?->isClient()) {
            $this->addError('wait', 'Para receber avisos, entre com uma conta Cliente.');

            return;
        }

        if (! $this->canWait || ! array_key_exists($this->waitPeriod, WaitlistEntry::PERIODS)) {
            return;
        }

        if (! in_array($this->waitPeriod, $this->waitPeriods, true)) {
            $this->addError('wait', 'Nesta parte do dia ainda há horas livres (ou o negócio está fechado). Escolha outra.');

            return;
        }

        $active = WaitlistEntry::where('user_id', $user->id)->waiting()->whereDate('date', '!=', $this->date)->count();

        if ($active >= WaitlistEntry::MAX_ACTIVE) {
            $this->addError('wait', 'Já tem '.WaitlistEntry::MAX_ACTIVE.' avisos ativos. Apague um em «As minhas marcações».');

            return;
        }

        WaitlistEntry::updateOrCreate(
            ['user_id' => $user->id, 'business_id' => $this->business->id, 'date' => $this->date],
            [
                'period' => $this->waitPeriod,
                'service_ids' => $this->reserving ? null : array_values($this->selected),
                'staff_member_id' => $this->reserving ? null : $this->staffId,
                'party_size' => $this->reserving ? $this->party : null,
                'zone_id' => $this->reserving ? $this->zoneId : null,
                'notified_at' => null,
            ],
        );

        $this->waitOpen = false;
        unset($this->waitEntry);
    }

    public function leaveWaitlist(): void
    {
        $this->waitEntry?->delete();
        unset($this->waitEntry);
    }

    public function selectTime(string $time): void
    {
        $this->time = $time;
    }

    public function goToDetails(): void
    {
        if ($this->staying) {
            if (! $this->chosenStay) {
                $this->addError('unitType', 'Escolha uma opção.');

                return;
            }

            $this->step = 3;

            return;
        }

        if (! $this->time) {
            $this->addError('slot', 'Escolha um horário.');

            return;
        }

        $this->step = 3;
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
        $this->resetErrorBag();
    }

    public function confirm(CreateBooking $action): void
    {
        if (auth()->user()?->isBusiness()) {
            $this->addError('account', 'Está a usar uma conta Empresa. Para marcar, saia e entre com uma conta Cliente.');

            return;
        }

        $this->track('confirm');

        $this->validate([
            'guestNames.*' => ['nullable', 'string', 'max:80', new \App\Rules\CleanContent],
            'notes' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            'accept' => ['accepted'],
        ], ['accept.accepted' => 'Tem de aceitar as regras para marcar.'], ['notes' => 'observações']);

        $newAddress = $this->isHome && ! $this->chosenAddress();

        if ($newAddress) {
            $this->validate([
                'home_municipality' => ['required', Rule::in($this->business->homeZones())],
                'home_neighborhood' => ['required', 'string', 'max:60'],
                'home_address' => ['required', 'string', 'max:255'],
                'home_landmark' => ['nullable', 'string', 'max:160'],
            ], ['home_municipality.in' => 'O negócio não atende ao domicílio neste município.'], [
                'home_municipality' => 'município', 'home_neighborhood' => 'bairro', 'home_address' => 'morada', 'home_landmark' => 'ponto de referência',
            ]);
        }

        // Sem sessão: cria a conta Cliente ou entra, sem sair da marcação.
        if (! auth()->check()) {
            match ($this->authMode) {
                'phone' => $this->phoneClient(),
                'login' => $this->loginClient(),
                default => $this->registerClient(),
            };

            if (! auth()->check()) {
                return;
            }
        }

        $this->validate([
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
        ], [], ['name' => 'nome', 'phone' => 'telefone']);

        $user = auth()->user();

        // O telefone é o que o negócio usa para reconhecer o cliente: fica guardado na conta.
        if (CreateBooking::normalizePhone($this->phone) !== $user->phone || $this->name !== $user->name) {
            $user->update(['name' => $this->name, 'phone' => CreateBooking::normalizePhone($this->phone)]);
        }

        $key = 'booking:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError('phone', 'Demasiadas tentativas. Tente novamente dentro de alguns minutos.');

            return;
        }

        RateLimiter::hit($key, 600);

        try {
            $booking = $this->staying
                ? app(CreateStay::class)->handle(
                    $this->business,
                    (int) $this->unitTypeId,
                    CarbonImmutable::parse($this->stayIn),
                    CarbonImmutable::parse($this->stayOut),
                    $this->guests,
                    ['name' => $user->name, 'phone' => $user->phone, 'email' => $user->email, 'notes' => $this->notes],
                    $this->accept,
                    $user,
                    $this->rentPeriod,
                    $this->rentQty,
                    $this->rentTime ?: null,
                )
                : ($this->reserving
                ? app(CreateReservation::class)->handle(
                    $this->business,
                    $this->party,
                    CarbonImmutable::parse("{$this->date} {$this->time}"),
                    ['name' => $user->name, 'phone' => $user->phone, 'email' => $user->email, 'notes' => $this->notes],
                    $this->accept,
                    $this->zoneId,
                    $user,
                )
                : $action->handle(
                $this->business,
                $this->selected,
                CarbonImmutable::parse("{$this->date} {$this->time}"),
                ['name' => $user->name, 'phone' => $user->phone, 'email' => $user->email, 'notes' => $this->notes],
                $this->accept,
                $this->staffId,
                $user,
                $this->isHome ? $this->homeData() : null,
                $this->dealId,
                $this->people,
                $this->guestNames,
            ));
        } catch (ValidationException $e) {
            if (isset($e->errors()['dates']) || isset($e->errors()['guests'])) {
                $this->step = 1;
            }

            if (isset($e->errors()['unitType'])) {
                $this->step = 2;
                $this->unitTypeId = null;
                unset($this->stayOptions, $this->chosenStay);
            }

            // O horário pode ter sido ocupado por outra pessoa entretanto: volta à escolha de horário.
            if (isset($e->errors()['slot'])) {
                $this->step = 2;
                $this->time = null;
                unset($this->availableTimes);
            }

            if (isset($e->errors()['services']) || isset($e->errors()['location']) || isset($e->errors()['party'])) {
                $this->step = 1;
            }

            if (isset($e->errors()['staff'])) {
                $this->step = 2;
                $this->staffId = null;
                $this->time = null;
                unset($this->chosenStaff, $this->availableTimes);
            }

            throw $e;
        }

        if ($newAddress && $this->saveAddress) {
            $this->rememberAddress($user);
        }

        $this->track('booked');

        $this->redirectRoute('client.home', ['nova' => $booking->id]);
    }

    /** Morada guardada escolhida (só da própria conta). */
    private function chosenAddress(): ?ClientAddress
    {
        return $this->addressId ? $this->savedAddresses->firstWhere('id', $this->addressId) : null;
    }

    private function homeData(): array
    {
        $saved = $this->chosenAddress();

        return $saved
            ? $saved->only(['municipality', 'neighborhood', 'address', 'landmark'])
            : ['municipality' => $this->home_municipality, 'neighborhood' => trim($this->home_neighborhood), 'address' => trim($this->home_address), 'landmark' => trim($this->home_landmark)];
    }

    /** Guarda a morada nova na conta (no máximo ClientAddress::MAX_PER_USER, as mais recentes). */
    private function rememberAddress(User $user): void
    {
        $user->addresses()->firstOrCreate(collect($this->homeData())->map(fn ($v) => $v ?: null)->all());

        $user->addresses()->get()->slice(ClientAddress::MAX_PER_USER)->each->delete();
    }

    private function registerClient(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:120', 'unique:'.User::class],
            'password' => ['required', 'string', Password::defaults()],
        ], ['email.unique' => 'Já existe uma conta com este email. Escolha "Já tenho conta" para entrar.'], [
            'name' => 'nome', 'phone' => 'telefone', 'password' => 'palavra-passe',
        ]);

        $key = 'register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Foram criadas muitas contas a partir desta ligação. Tente mais tarde.');

            return;
        }

        RateLimiter::hit($key, 3600);

        $user = User::create([
            'name' => $data['name'],
            'phone' => CreateBooking::normalizePhone($data['phone']),
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'account_type' => 'client',
        ]);

        event(new Registered($user));
        Auth::login($user);
        session()->regenerate();
        $this->password = '';
    }

    private function loginClient(): void
    {
        $this->validate([
            'loginEmail' => ['required', 'email'],
            'loginPassword' => ['required', 'string'],
        ], [], ['loginEmail' => 'email', 'loginPassword' => 'palavra-passe']);

        $key = 'login:'.mb_strtolower($this->loginEmail).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('loginEmail', 'Demasiadas tentativas. Tente daqui a '.RateLimiter::availableIn($key).' segundos.');

            return;
        }

        if (! Auth::attempt(['email' => $this->loginEmail, 'password' => $this->loginPassword])) {
            RateLimiter::hit($key);
            $this->addError('loginEmail', 'Email ou palavra-passe incorretos.');

            return;
        }

        RateLimiter::clear($key);

        if (! Auth::user()->isClient()) {
            Auth::logout();
            $this->addError('loginEmail', 'Esta é uma conta Empresa. Para marcar, use uma conta Cliente.');

            return;
        }

        session()->regenerate();
        $this->loginPassword = '';
        $this->fillFromAccount();
    }

    private function selectFirstAvailableDay(): void
    {
        foreach (array_slice($this->days, 0, 21) as $day) {
            if (! $day['open']) {
                continue;
            }
            $this->date = $day['date'];
            unset($this->availableTimes);

            if (! empty($this->availableTimes)) {
                return;
            }
        }

        $this->date = collect($this->days)->firstWhere('open', true)['date'] ?? null;
        unset($this->availableTimes);
    }
}; ?>

<div class="mx-auto w-full max-w-5xl px-4 pb-32 pt-8 sm:px-6 sm:pt-12 lg:pb-12">
    {{-- Cabeçalho do negócio --}}
    <header class="mb-8 animate-fade-up">
        @if ($business->coverUrl())
            <img src="{{ $business->coverUrl() }}" alt="{{ $business->name }}" class="mb-5 aspect-[3/1] w-full rounded-2xl object-cover shadow-[var(--shadow-lift)] sm:aspect-[4/1]">
        @endif
        <div class="flex items-start gap-4">
            <div class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-brand-600 text-2xl font-extrabold text-white shadow-[var(--shadow-lift)] sm:size-16">
                @if ($business->logoUrl())
                    <img src="{{ $business->logoUrl() }}" alt="" class="size-full object-cover">
                @else
                    {{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}
                @endif
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <h1 class="text-2xl font-extrabold tracking-tight text-zinc-900 sm:text-3xl dark:text-white">{{ $business->name }}</h1>
                    @if (auth()->user()?->isClient())
                        @php($isFav = in_array('business', $this->favoriteIds, true))
                        <button type="button" wire:click="toggleFavorite" aria-pressed="{{ $isFav ? 'true' : 'false' }}" aria-label="{{ $isFav ? 'Remover dos favoritos' : 'Adicionar aos favoritos' }}"
                            class="rounded-full p-1.5 transition hover:bg-rose-50 active:scale-90 dark:hover:bg-rose-950/40">
                            <flux:icon.heart :variant="$isFav ? 'solid' : 'outline'" class="size-6 {{ $isFav ? 'text-rose-500' : 'text-zinc-400' }}" />
                        </button>
                    @endif
                    {{-- Partilhar: menu do telemóvel, ou WhatsApp no computador --}}
                    <button type="button" aria-label="Partilhar" title="Partilhar"
                        x-data="{ share() { const d = { title: @js($business->name), text: @js(($business->isContactOnly() ? 'Conheça ' : 'Marque em ').$business->name.':'), url: @js(url($business->slug)) }; navigator.share ? navigator.share(d).catch(() => {}) : window.open('https://wa.me/?text=' + encodeURIComponent(d.text + ' ' + d.url), '_blank') } }"
                        x-on:click="share()" class="ml-auto rounded-full p-1.5 text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600 active:scale-90 dark:hover:bg-zinc-800">
                        <flux:icon.share class="size-6" />
                    </button>
                </div>
                @if ($business->description)
                    <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $business->description }}</p>
                @endif
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-500">
                    @php($headRating = $business->rating())
                    @if ($headRating['count'] > 0)
                        <span class="inline-flex items-center gap-1 font-semibold text-zinc-700 dark:text-zinc-300"><flux:icon.star variant="micro" class="text-amber-400" /> {{ number_format($headRating['avg'], 1, ',', '') }} <span class="font-normal text-zinc-500">({{ $headRating['count'] }})</span></span>
                    @endif
                    @if ($business->categoryLabel())
                        <span class="inline-flex items-center gap-1"><flux:icon :name="$business->category->icon()" variant="micro" /> {{ $business->categoryLabel() }}</span>
                    @endif
                    @if ($business->isHomeOnly())
                        <span class="inline-flex items-center gap-1 font-semibold text-brand-700 dark:text-brand-300"><flux:icon.home variant="micro" /> Só ao domicílio · vai até si</span>
                    @elseif ($business->locationLine() || $business->address)
                        <span class="inline-flex items-center gap-1"><flux:icon.map-pin variant="micro" /> {{ $business->locationLine() ?? $business->address }}</span>
                    @endif
                    @if ($business->phone)
                        <a href="tel:{{ preg_replace('/\s+/', '', $business->phone) }}" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.phone variant="micro" /> {{ $business->phone }}</a>
                    @endif
                </div>
                <x-badges :business="$business" class="mt-2" />
            </div>
        </div>

        @php($photos = $business->photos)
        @if ($photos->isNotEmpty())
            {{-- Galeria: tira de fotos; toque abre em grande --}}
            <div x-data="{ open: null, photos: @js($photos->map->url()->values()) }" class="mt-6">
                <div class="-mx-4 flex snap-x gap-2 overflow-x-auto px-4 py-1 [scrollbar-width:none] sm:-mx-1 sm:px-1">
                    @foreach ($photos as $i => $photo)
                        <button type="button" x-on:click="open = {{ $i }}" class="size-28 shrink-0 snap-start overflow-hidden rounded-xl bg-zinc-100 sm:size-32 dark:bg-zinc-800" aria-label="Ver foto {{ $i + 1 }}">
                            <img src="{{ $photo->smallUrl() }}" alt="" loading="lazy" decoding="async" class="size-full object-cover transition hover:scale-105">
                        </button>
                    @endforeach
                </div>

                {{-- Fora do cabeçalho (que tem animação), para cobrir o ecrã todo --}}
                <template x-teleport="body">
                <div x-show="open !== null" x-cloak x-transition.opacity x-on:keydown.escape.window="open = null"
                    x-on:keydown.arrow-right.window="if (open !== null) open = (open + 1) % photos.length"
                    x-on:keydown.arrow-left.window="if (open !== null) open = (open - 1 + photos.length) % photos.length"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4" x-on:click.self="open = null" role="dialog" aria-label="Fotos">
                    <img :src="photos[open]" alt="" class="max-h-full max-w-full rounded-xl object-contain">
                    <button type="button" x-on:click="open = null" class="absolute right-4 top-4 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" aria-label="Fechar"><flux:icon.x-mark /></button>
                    <template x-if="photos.length > 1">
                        <div>
                            <button type="button" x-on:click="open = (open - 1 + photos.length) % photos.length" class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" aria-label="Anterior"><flux:icon.chevron-left /></button>
                            <button type="button" x-on:click="open = (open + 1) % photos.length" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" aria-label="Seguinte"><flux:icon.chevron-right /></button>
                        </div>
                    </template>
                </div>
                </template>
            </div>
        @endif

        @if (! $business->usesStays() && ! $business->usesTables() && ! $business->isContactOnly())
            <livewire:queue.join :business="$business" />
        @endif

        @include('livewire.booking.partials.deals-banner')
        @include('livewire.booking.partials.promotions-banner')

        @if ($business->notice)
            <div class="mt-6 flex gap-3 rounded-2xl border border-highlight-400/40 bg-highlight-400/10 p-4 text-sm text-zinc-800 animate-fade-in dark:text-zinc-200">
                <flux:icon.megaphone variant="mini" class="mt-0.5 shrink-0 text-highlight-600" />
                <p>{{ $business->notice }}</p>
            </div>
        @endif
    </header>

    @if ($business->isContactOnly() || ($business->usesTables() && ! $this->reserving) || ($business->usesStays() && ! $this->staying))
        @include('livewire.booking.partials.contact-page')
    @else
    {{-- Indicador de passos --}}
    <ol class="mb-6 flex items-center gap-2 text-sm font-medium" aria-label="Passos">
        @foreach ($this->staying ? [1 => 'Datas', 2 => ucfirst($business->stayWords()['unit']), 3 => 'Os seus dados'] : [1 => $this->reserving ? 'Pessoas' : 'Serviços', 2 => 'Data e hora', 3 => 'Os seus dados'] as $n => $label)
            <li class="flex items-center gap-2">
                <span @class([
                    'flex size-7 items-center justify-center rounded-full text-xs font-bold transition-colors duration-300',
                    'bg-brand-600 text-white' => $step >= $n,
                    'bg-zinc-200 text-zinc-500 dark:bg-zinc-800' => $step < $n,
                ])>
                    @if ($step > $n) <flux:icon.check variant="micro" /> @else {{ $n }} @endif
                </span>
                <span @class(['hidden sm:inline', 'text-zinc-900 dark:text-white' => $step === $n, 'text-zinc-400' => $step !== $n])>{{ $label }}</span>
                @if ($n < 3) <span class="h-px w-6 bg-zinc-300 sm:w-10 dark:bg-zinc-700"></span> @endif
            </li>
        @endforeach
    </ol>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- min-w-0: impede que a fila de dias (com scroll) alargue a coluna --}}
        <div class="min-w-0 lg:col-span-2">
            {{-- PASSO 1: pessoas e zona (reserva) ou serviços --}}
            @if ($this->staying && $step < 3)
                @include($step === 1 ? 'livewire.booking.partials.stay-step' : 'livewire.booking.partials.stay-types')
            @elseif ($step === 1 && $this->reserving)
                @include('livewire.booking.partials.reserve-step')
            @elseif ($step === 1)
                <section wire:key="step-1" class="animate-scale-in">
                    <h2 class="mb-4 text-lg font-bold">O que deseja marcar?</h2>
                    <flux:error name="services" class="mb-3" />

                    @if ($this->services->isEmpty())
                        <div class="card px-6 py-12 text-center text-zinc-500">Este negócio ainda não tem serviços disponíveis.</div>
                    @else
                        <div class="stagger grid gap-3 sm:grid-cols-2">
                            @foreach ($this->services as $service)
                                @php($isOn = in_array($service->id, $selected, true))
                                <div class="relative" wire:key="svc-{{ $service->id }}">
                                @if (auth()->user()?->isClient())
                                    @php($isFav = in_array($service->id, $this->favoriteIds, true))
                                    <button type="button" wire:click="toggleFavorite({{ $service->id }})" aria-label="{{ $isFav ? 'Remover dos favoritos' : 'Adicionar aos favoritos' }}"
                                        class="absolute right-2 top-2 z-10 rounded-full p-1.5 transition hover:bg-rose-50 active:scale-90 dark:hover:bg-rose-950/40">
                                        <flux:icon.heart :variant="$isFav ? 'solid' : 'outline'" class="size-5 {{ $isFav ? 'text-rose-500' : 'text-zinc-300 dark:text-zinc-600' }}" />
                                    </button>
                                @endif
                                <button type="button" wire:click="toggleService({{ $service->id }})"
                                    aria-pressed="{{ $isOn ? 'true' : 'false' }}"
                                    @class([
                                        'card card-interactive flex w-full items-start gap-3 p-4 text-left',
                                        '!border-brand-500 ring-2 ring-brand-500/30' => $isOn,
                                    ])>
                                    <span @class([
                                        'mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-md border-2 transition',
                                        'border-brand-600 bg-brand-600 text-white' => $isOn,
                                        'border-zinc-300 dark:border-zinc-600' => ! $isOn,
                                    ])>
                                        @if ($isOn) <flux:icon.check variant="micro" class="size-3.5 animate-pop" /> @endif
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block pr-7 font-semibold">{{ $service->name }}</span>
                                        @if ($service->location !== ServiceLocation::OnSite)
                                            <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700 dark:bg-brand-950/50 dark:text-brand-300">
                                                <flux:icon :name="$service->location->icon()" variant="micro" class="size-3" /> {{ $service->location->shortLabel() }}
                                            </span>
                                        @endif
                                        @if ($service->description)
                                            <span class="mt-0.5 block text-sm text-zinc-500 line-clamp-2">{{ $service->description }}</span>
                                        @endif
                                        <span class="mt-2 flex items-center justify-between text-sm">
                                            <span class="inline-flex items-center gap-1 text-zinc-500"><flux:icon.clock variant="micro" /> {{ format_duration($service->duration_minutes) }}</span>
                                            <span class="font-bold text-brand-700 dark:text-brand-300">{{ format_kz($service->price) }}</span>
                                        </span>
                                    </span>
                                </button>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @include('livewire.booking.partials.place-choice')

                    @include('livewire.booking.partials.business-info')
                </section>
            @endif

            {{-- PASSO 2: data e hora --}}
            @if ($step === 2 && ! $this->staying)
                <section wire:key="step-2" class="animate-scale-in">
                    @if ($this->maxPeople > 1)
                        <div class="mb-5 flex flex-wrap items-center gap-3">
                            <h2 class="text-lg font-bold">Quantas pessoas?</h2>
                            <div class="flex gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-800" role="radiogroup" aria-label="Pessoas">
                                @foreach (range(1, $this->maxPeople) as $n)
                                    <button type="button" wire:key="people-{{ $n }}" wire:click="setPeople({{ $n }})" role="radio" aria-checked="{{ $people === $n ? 'true' : 'false' }}" @class([
                                        'min-w-10 rounded-lg px-3 py-1.5 text-sm font-semibold transition',
                                        'bg-white text-brand-700 shadow-sm dark:bg-zinc-900 dark:text-brand-300' => $people === $n,
                                        'text-zinc-600 dark:text-zinc-400' => $people !== $n,
                                    ])>{{ $n }}</button>
                                @endforeach
                            </div>
                            @if ($people > 1)
                                <p class="w-full text-sm text-zinc-500">Cada pessoa é atendida por um profissional diferente, à mesma hora. Só aparecem as horas com {{ $people }} profissionais livres.</p>
                            @endif
                        </div>
                        <flux:error name="people" class="-mt-3 mb-3" />
                    @endif

                    @if (! $this->reserving && $this->staffOptions->count() > 1 && $people === 1)
                        <h2 class="mb-3 text-lg font-bold">Com quem?</h2>
                        <div class="-mx-4 mb-6 flex snap-x gap-2 overflow-x-auto px-4 pb-2 pt-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0" role="radiogroup" aria-label="Profissional">
                            <button type="button" wire:click="selectStaff(null)" role="radio" aria-checked="{{ $staffId === null ? 'true' : 'false' }}"
                                @class([
                                    'flex shrink-0 snap-start items-center gap-2 rounded-full border py-1.5 pl-1.5 pr-4 text-sm font-semibold transition duration-200',
                                    'border-brand-600 bg-brand-600 text-white shadow-[var(--shadow-lift)]' => $staffId === null,
                                    'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => $staffId !== null,
                                ])>
                                <span @class(['flex size-7 items-center justify-center rounded-full', 'bg-white/20' => $staffId === null, 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' => $staffId !== null])>
                                    <flux:icon.sparkles variant="micro" />
                                </span>
                                Qualquer disponível
                            </button>
                            @foreach ($this->staffOptions as $member)
                                @php($isOn = $staffId === $member->id)
                                <button type="button" wire:key="staff-{{ $member->id }}" wire:click="selectStaff({{ $member->id }})" role="radio" aria-checked="{{ $isOn ? 'true' : 'false' }}"
                                    @class([
                                        'flex shrink-0 snap-start items-center gap-2 rounded-full border py-1.5 pl-1.5 pr-4 text-sm font-semibold transition duration-200',
                                        'border-brand-600 bg-brand-600 text-white shadow-[var(--shadow-lift)]' => $isOn,
                                        'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => ! $isOn,
                                    ])>
                                    <span class="flex size-7 items-center justify-center rounded-full text-[11px] font-bold text-white {{ $member->colorClasses() }}">{{ $member->initials() }}</span>
                                    {{ $member->name }}
                                </button>
                            @endforeach
                        </div>
                        <flux:error name="staff" class="-mt-3 mb-3" />
                    @endif

                    <h2 class="mb-4 text-lg font-bold">Escolha o dia e a hora</h2>

                    <div class="-mx-4 mb-6 flex snap-x gap-2 overflow-x-auto px-4 pb-2 pt-1 sm:-mx-1 sm:px-1" role="listbox" aria-label="Dias">
                        @foreach ($this->days as $day)
                            @php($isOn = $date === $day['date'])
                            <button type="button" wire:key="day-{{ $day['date'] }}" wire:click="selectDate('{{ $day['date'] }}')" @disabled(! $day['open'])
                                role="option" aria-selected="{{ $isOn ? 'true' : 'false' }}"
                                @class([
                                    'flex w-16 shrink-0 snap-start flex-col items-center rounded-2xl border py-3 transition duration-200',
                                    'border-brand-600 bg-brand-600 text-white shadow-[var(--shadow-lift)]' => $isOn,
                                    'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => ! $isOn && $day['open'],
                                    'cursor-not-allowed border-transparent bg-transparent text-zinc-300 dark:text-zinc-700' => ! $day['open'],
                                ])>
                                <span class="text-xs font-medium uppercase">{{ $day['day']->translatedFormat('D') }}</span>
                                <span class="text-xl font-extrabold leading-tight">{{ $day['day']->format('j') }}</span>
                                <span class="text-[11px]">{{ $day['day']->translatedFormat('M') }}</span>
                            </button>
                        @endforeach
                    </div>

                    <flux:error name="slot" class="mb-3" />

                    <div wire:loading.class="opacity-50" wire:target="selectDate, selectStaff" class="transition-opacity">
                        @forelse ($this->availableTimes as $period => $times)
                            <div wire:key="period-{{ $date }}-{{ $period }}" class="mb-5 animate-fade-in">
                                <h3 class="mb-2 text-sm font-semibold text-zinc-500">{{ $period }}</h3>
                                <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                    @foreach ($times as $slot)
                                        <button type="button" wire:key="slot-{{ $date }}-{{ $slot }}" wire:click="selectTime('{{ $slot }}')"
                                            @class([
                                                'rounded-xl border py-2.5 text-sm font-semibold tabular-nums transition duration-150 active:scale-95',
                                                'border-brand-600 bg-brand-600 text-white' => $time === $slot,
                                                'border-zinc-200 bg-white hover:border-brand-400 hover:text-brand-700 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:text-brand-300' => $time !== $slot,
                                            ])>{{ $slot }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <div class="card px-6 py-10 text-center animate-fade-in">
                                <flux:icon.calendar-days class="mx-auto mb-2 size-8 text-zinc-300" />
                                <p class="font-medium">Sem horários livres neste dia</p>
                                <p class="text-sm text-zinc-500">Experimente outro dia{{ $this->canWait ? ', ou peça para ser avisado se abrir vaga' : '' }}.</p>
                            </div>
                        @endforelse

                        @include('livewire.booking.partials.waitlist', ['full' => empty($this->availableTimes)])
                    </div>
                </section>
            @endif

            {{-- PASSO 3: dados e regras --}}
            @if ($step === 3)
                <section wire:key="step-3" class="animate-scale-in">
                    <h2 class="mb-4 text-lg font-bold">Os seus dados</h2>

                    <form id="booking-form" wire:submit="confirm" class="space-y-6">
                        @include('livewire.booking.partials.home-address')

                        <div class="card space-y-5 p-5 sm:p-6">
                            @auth
                                @if (auth()->user()->isClient())
                                    <div class="flex items-center gap-3 rounded-xl bg-brand-50 p-3 text-sm dark:bg-brand-950/50">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">{{ auth()->user()->initials() }}</span>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-semibold">{{ $this->reserving || $this->staying ? 'A reservar' : 'A marcar' }} com a sua conta</div>
                                            <div class="truncate text-zinc-600 dark:text-zinc-400">{{ auth()->user()->contactLine() }}</div>
                                        </div>
                                    </div>
                                    <div class="grid gap-5 sm:grid-cols-2">
                                        <flux:input wire:model="name" label="Nome" autocomplete="name" required />
                                        <flux:input wire:model="phone" label="Telefone" type="tel" autocomplete="tel" placeholder="923 000 000" required />
                                    </div>
                                @else
                                    <flux:callout icon="exclamation-triangle" color="amber">
                                        <flux:callout.text>Está a usar uma conta Empresa. Para {{ $this->reserving || $this->staying ? 'reservar' : 'marcar' }}, saia e entre com uma conta Cliente.</flux:callout.text>
                                    </flux:callout>
                                    <flux:error name="account" />
                                @endif
                            @else
                                <x-google-error />
                                <x-google-button divider="after" wire:click.prevent="continueWithGoogle" />

                                @if ($authMode === 'phone')
                                    <p class="text-sm text-zinc-500">Sem palavra-passe: enviamos um código por {{ config('messaging.channel') === 'whatsapp' ? 'WhatsApp' : 'SMS' }} para confirmar o seu número. Depois vê e gere as suas marcações num só sítio.</p>
                                    <flux:input wire:model="name" label="Nome" autocomplete="name" required />
                                    <flux:field>
                                        <flux:label>Telemóvel</flux:label>
                                        <div class="flex gap-2">
                                            <flux:input wire:model="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="923 000 000" class="min-w-0 flex-1" />
                                            <flux:button wire:click="sendPhoneCode" wire:loading.attr="disabled" wire:target="sendPhoneCode" class="shrink-0">{{ $codeSent ? 'Reenviar' : 'Enviar código' }}</flux:button>
                                        </div>
                                        <flux:error name="phone" />
                                    </flux:field>
                                    @if ($codeSent)
                                        <flux:field>
                                            <flux:label>Código recebido</flux:label>
                                            <flux:input wire:model="phoneCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6 dígitos" class="max-w-40 tracking-[0.3em]" />
                                            <flux:description>Enviámos para {{ $phone }}. Pode demorar até um minuto.</flux:description>
                                            <flux:error name="phoneCode" />
                                        </flux:field>
                                    @endif
                                    <p class="-mt-2 text-xs text-zinc-500">
                                        Ao continuar, aceita os <a href="{{ route('legal.terms') }}" target="_blank" class="underline hover:text-brand-600">Termos</a>
                                        e a <a href="{{ route('legal.privacy') }}" target="_blank" class="underline hover:text-brand-600">Política de privacidade</a>.
                                        <button type="button" wire:click="$set('authMode', 'register')" class="ml-1 font-semibold text-brand-700 underline dark:text-brand-300">Prefiro usar email</button>
                                    </p>
                                @else
                                <div>
                                    <p class="mb-3 text-sm text-zinc-500">Para marcar precisa de uma conta. Depois vê e gere todas as suas marcações num só sítio.
                                        <button type="button" wire:click="$set('authMode', 'phone')" class="font-semibold text-brand-700 underline dark:text-brand-300">Usar só o telefone</button></p>
                                    <div class="grid grid-cols-2 gap-1 rounded-xl bg-zinc-100 p-1 text-sm font-semibold dark:bg-zinc-800" role="tablist">
                                        @foreach (['register' => 'Criar conta', 'login' => 'Já tenho conta'] as $mode => $label)
                                            <button type="button" role="tab" aria-selected="{{ $authMode === $mode ? 'true' : 'false' }}" wire:click="$set('authMode', '{{ $mode }}')" @class([
                                                'rounded-lg py-2 transition',
                                                'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-white' => $authMode === $mode,
                                                'text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300' => $authMode !== $mode,
                                            ])>{{ $label }}</button>
                                        @endforeach
                                    </div>
                                </div>

                                @if ($authMode === 'register')
                                    <flux:input wire:model="name" label="Nome" autocomplete="name" required />
                                    <div class="grid gap-5 sm:grid-cols-2">
                                        <flux:input wire:model="phone" label="Telefone" type="tel" autocomplete="tel" placeholder="923 000 000" required />
                                        <flux:input wire:model="email" label="Email" type="email" autocomplete="email" placeholder="nome@exemplo.com" required />
                                    </div>
                                    <flux:input wire:model="password" label="Palavra-passe" type="password" autocomplete="new-password" placeholder="Mínimo 8 caracteres" viewable required />
                                    <p class="-mt-2 text-xs text-zinc-500">
                                        Ao criar conta, aceita os <a href="{{ route('legal.terms') }}" target="_blank" class="underline hover:text-brand-600">Termos</a>
                                        e a <a href="{{ route('legal.privacy') }}" target="_blank" class="underline hover:text-brand-600">Política de privacidade</a>.
                                    </p>
                                @else
                                    <flux:input wire:model="loginEmail" label="Email" type="email" autocomplete="email" required />
                                    <flux:input wire:model="loginPassword" label="Palavra-passe" type="password" autocomplete="current-password" viewable required />
                                    <a href="{{ route('password.request') }}" target="_blank" class="-mt-2 block text-xs text-zinc-500 underline hover:text-brand-600">Esqueceu a palavra-passe?</a>
                                @endif
                                @endif
                            @endauth

                            @if ($people > 1)
                                <div class="space-y-2">
                                    <flux:label>Quem vem consigo? (opcional)</flux:label>
                                    @foreach (range(0, $people - 2) as $i)
                                        <flux:input wire:model="guestNames.{{ $i }}" wire:key="guest-{{ $i }}" maxlength="80" :placeholder="'Acompanhante '.($i + 1)" />
                                    @endforeach
                                </div>
                            @endif

                            <flux:textarea wire:model="notes" label="Observações" rows="2" :placeholder="match (true) { $this->staying => 'Ex.: Chego por volta das 20h (opcional)', $this->reserving => 'Ex.: Aniversário, cadeira de bebé (opcional)', default => 'Ex.: É a primeira vez, quero só aparar (opcional)' }" />
                        </div>

                        <div class="card p-5 sm:p-6">
                            <h3 class="mb-3 font-bold">Regras de {{ $business->name }}</h3>
                            <ul class="space-y-3.5 text-sm leading-relaxed">
                                @if ($this->reserving && ($zoneRules = $this->chosenZone?->rulesLine()))
                                    <li class="-mx-2 flex gap-2.5 rounded-lg bg-highlight-400/10 px-2 py-2 font-medium text-highlight-600 dark:text-highlight-400">
                                        <flux:icon.information-circle variant="mini" class="mt-px shrink-0" />
                                        <span>{{ $this->chosenZone->name }}: {{ $zoneRules }}</span>
                                    </li>
                                @endif
                                @foreach ($this->staying ? $business->stayRules($this->chosenStay['total'] ?? null, $rentPeriod) : $business->publicRules($this->total, reservation: $this->reserving) as $rule)
                                    <li @class(['flex gap-2.5', 'rounded-lg bg-highlight-400/10 px-2 py-2 -mx-2 font-medium text-highlight-600 dark:text-highlight-400' => $rule['highlight'] ?? false])>
                                        <flux:icon :name="$rule['icon']" variant="mini" class="mt-px shrink-0 {{ ($rule['highlight'] ?? false) ? '' : 'text-zinc-400' }}" />
                                        <span>{{ $rule['text'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                                <flux:checkbox wire:model="accept" label="Li e aceito as regras" />
                                <flux:error name="accept" />
                                <p class="mt-3 text-xs text-zinc-500">
                                    Os seus dados são usados só para gerir esta {{ $this->reserving || $this->staying ? 'reserva' : 'marcação' }}. Veja a
                                    <a href="{{ route('legal.privacy') }}" target="_blank" class="underline hover:text-brand-600">Política de privacidade</a>.
                                </p>
                            </div>
                        </div>
                    </form>
                </section>
            @endif
        </div>

        {{-- Resumo (fixo ao lado no computador, barra em baixo no telemóvel) --}}
        <aside class="lg:col-span-1">
            <div class="card hidden p-5 lg:sticky lg:top-6 lg:block animate-fade-up [animation-delay:120ms]">
                @if ($this->staying)
                    @include('livewire.booking.partials.stay-summary')
                @elseif ($this->reserving)
                    @include('livewire.booking.partials.reserve-summary')
                @else
                @include('livewire.booking.partials.summary', ['chosen' => $this->chosen, 'total' => $this->total, 'duration' => $this->duration, 'staff' => $this->chosenStaff, 'showStaff' => $step > 1 && $this->staffOptions->count() > 1, 'isHome' => $this->isHome, 'travelFee' => $this->travelFee, 'dealDiscount' => $this->dealDiscount, 'promo' => $this->promo, 'people' => $people])
                @endif
            </div>
        </aside>
    </div>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-zinc-200 bg-white/90 p-4 backdrop-blur-lg lg:hidden dark:border-zinc-800 dark:bg-zinc-900/90">
        <div class="mx-auto flex max-w-5xl items-center gap-3">
            @if ($step > 1)
                <flux:button variant="ghost" icon="arrow-left" wire:click="back" aria-label="Voltar" />
            @endif
            <div class="min-w-0 flex-1 text-sm leading-tight">
                @if ($this->staying)
                    <div class="font-bold">{{ $this->chosenStay ? format_kz($this->chosenStay['total']) : ($guests === 1 ? '1 pessoa' : $guests.' pessoas') }}</div>
                    <div class="truncate text-zinc-500">
                        @if ($this->stayQuote) {{ $this->stayAmount }} · {{ $this->stayLabel }} @else Escolha {{ $rentPeriod === 'day' ? 'as datas' : 'quando' }} @endif
                    </div>
                @elseif ($this->reserving)
                    <div class="font-bold">{{ $party === 1 ? '1 pessoa' : $party.' pessoas' }}{{ $this->chosenZone ? ' · '.$this->chosenZone->name : '' }}</div>
                    <div class="truncate text-zinc-500">
                        @if ($time) {{ CarbonImmutable::parse($date)->translatedFormat('D, j M') }} às {{ $time }} @else Escolha o dia e a hora @endif
                    </div>
                @elseif ($this->chosen->count())
                    <div class="font-bold">{{ format_kz($this->total) }}</div>
                    <div class="truncate text-zinc-500">
                        {{ format_duration($this->duration) }}@if ($time) · {{ CarbonImmutable::parse($date)->translatedFormat('D, j M') }} às {{ $time }}@endif
                    </div>
                @else
                    <span class="text-zinc-500">Escolha um ou mais serviços</span>
                @endif
            </div>
            @include('livewire.booking.partials.next-button', ['chosen' => $this->chosen, 'reserving' => $this->reserving || $this->staying])
        </div>
    </div>
    @endif
</div>

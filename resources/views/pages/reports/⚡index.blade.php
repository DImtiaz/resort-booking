<?php

use App\Services\ReportService;
use App\Support\ReportPeriod;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Daily / monthly / custom reports. Money section only for the owner. */
new #[Title('Reports')] class extends Component {
    #[Url(except: 'daily')]
    public string $mode = 'daily';

    #[Url(except: '')]
    public string $date = '';

    #[Url(except: '')]
    public string $month = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->mode = in_array($this->mode, ReportPeriod::MODES, true) ? $this->mode : 'daily';
        $this->date = $this->valid($this->date, 'Y-m-d') ? $this->date : today()->toDateString();
        $this->month = $this->valid($this->month, 'Y-m') ? $this->month : today()->format('Y-m');
        $this->from = $this->valid($this->from, 'Y-m-d') ? $this->from : today()->startOfMonth()->toDateString();
        $this->to = $this->valid($this->to, 'Y-m-d') ? $this->to : today()->toDateString();
    }

    private function valid(string $value, string $format): bool
    {
        $d = \DateTime::createFromFormat('!'.$format, $value);

        return $d && $d->format($format) === $value;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'in:'.implode(',', ReportPeriod::MODES)],
            'date' => ['required_if:mode,daily', 'date_format:Y-m-d'],
            'month' => ['required_if:mode,monthly', 'date_format:Y-m'],
            'from' => ['required_if:mode,custom', 'date_format:Y-m-d'],
            'to' => ['required_if:mode,custom', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$this->latestTo()],
        ];
    }

    /** Custom ranges are capped at ~1 year to keep reports fast. */
    private function latestTo(): string
    {
        return $this->valid($this->from, 'Y-m-d') ? \Carbon\CarbonImmutable::parse($this->from)->addYear()->toDateString() : '2999-12-31';
    }

    public function updated(): void
    {
        $this->validate();
    }

    #[Computed]
    public function period(): ?ReportPeriod
    {
        if ($this->getErrorBag()->isNotEmpty()) {
            return null;
        }

        return rescue(fn () => ReportPeriod::fromInput($this->mode, $this->date, $this->month, $this->from, $this->to), null, false);
    }

    #[Computed]
    public function summary(): ?array
    {
        return $this->period ? app(ReportService::class)->summary($this->period) : null;
    }

    /** Owner only — never computed for staff. */
    #[Computed]
    public function money(): ?array
    {
        return ($this->period && Gate::allows('view-money')) ? app(ReportService::class)->moneyFor($this->period) : null;
    }

    public function pdfUrl(): string
    {
        return route('reports.pdf', array_filter([
            'mode' => $this->mode,
            'date' => $this->mode === 'daily' ? $this->date : null,
            'month' => $this->mode === 'monthly' ? $this->month : null,
            'from' => $this->mode === 'custom' ? $this->from : null,
            'to' => $this->mode === 'custom' ? $this->to : null,
        ]));
    }
}; ?>

<section class="w-full">
    <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-2">
        <flux:heading size="xl" level="1">{{ __('reports.title') }}</flux:heading>
        @if ($this->summary)
            <div class="flex gap-2">
                <flux:button icon="printer" x-on:click="window.print()">{{ __('reports.print') }}</flux:button>
                <flux:button icon="document-arrow-down" :href="$this->pdfUrl()" target="_blank" data-test="report-pdf">{{ __('reports.pdf') }}</flux:button>
            </div>
        @endif
    </div>

    {{-- Period picker --}}
    <div class="no-print mb-6 grid gap-3">
        <flux:radio.group wire:model.live="mode" variant="segmented">
            @foreach (__('reports.modes') as $value => $label)
                <flux:radio :value="$value" :label="$label" />
            @endforeach
        </flux:radio.group>
        <div class="grid grid-cols-2 gap-3 sm:max-w-md">
            @if ($mode === 'daily')
                <div class="col-span-2 min-w-0"><flux:input type="date" wire:model.live="date" :label="__('reports.date')" /></div>
            @elseif ($mode === 'monthly')
                <div class="col-span-2 min-w-0"><flux:input type="month" wire:model.live="month" :label="__('reports.month')" /></div>
            @else
                <div class="min-w-0"><flux:input type="date" wire:model.live="from" :label="__('reports.from')" /></div>
                <div class="min-w-0"><flux:input type="date" wire:model.live="to" :label="__('reports.to')" /></div>
            @endif
        </div>
    </div>

    @if ($s = $this->summary)
        <div class="print-only mb-3">
            <div class="text-lg font-bold">{{ \App\Models\Setting::get('hotel_name') }} — {{ __('reports.title') }}</div>
        </div>
        <flux:heading size="lg" class="mb-3">{{ __('reports.modes.'.$s['period']->mode) }}: {{ $s['period']->label() }}</flux:heading>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-5" data-test="report-stats">
            @foreach ([
                [__('reports.bookings'), format_number($s['bookings']->count())],
                [__('reports.guests'), format_number($s['guests'])],
                [__('reports.nights_sold'), format_number($s['nights_sold'])],
                [__('reports.occupancy'), \App\Support\Format::digits((string) $s['occupancy']).'%'],
                [__('reports.arrivals').' / '.__('reports.departures'), format_number($s['arrivals']).' / '.format_number($s['departures'])],
            ] as [$label, $value])
                <div class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                    <div class="text-xs text-zinc-500">{{ $label }}</div>
                    <div class="text-xl font-bold">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        @can('view-money')
            @if ($m = $this->money)
                <div class="mt-4 rounded-xl border-2 border-amber-300 p-4 dark:border-amber-700" data-test="report-money">
                    <flux:heading class="mb-3">{{ __('reports.money') }}</flux:heading>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div><div class="text-xs text-zinc-500">{{ __('reports.revenue') }}</div><div class="text-xl font-bold">{{ format_money($m['revenue']) }}</div></div>
                        <div><div class="text-xs text-zinc-500">{{ __('reports.payments_received') }}</div><div class="text-xl font-bold">{{ format_money($m['payments_total']) }}</div></div>
                        <div>
                            <div class="text-xs text-zinc-500">{{ __('reports.outstanding') }}</div>
                            <div class="text-xl font-bold text-rose-700 dark:text-rose-300">{{ format_money($m['outstanding']) }}</div>
                            <div class="text-[11px] text-zinc-500">{{ __('reports.outstanding_hint') }}</div>
                        </div>
                    </div>
                    <div class="mt-3 text-sm">
                        <div class="mb-1 font-medium">{{ __('reports.by_method') }}</div>
                        @forelse ($m['payments_by_method'] as $method => $amount)
                            <span class="me-3 inline-block">{{ \App\Enums\PaymentMethod::from($method)->label() }}: <b>{{ format_money($amount) }}</b></span>
                        @empty
                            <flux:text>{{ __('reports.no_payments') }}</flux:text>
                        @endforelse
                    </div>
                </div>
            @endif
        @endcan

        @if ($s['daily']->count() > 1)
            <flux:heading class="mb-2 mt-6">{{ __('reports.per_day') }}</flux:heading>
            <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="w-full text-sm">
                    <thead class="bg-zinc-50 text-start dark:bg-zinc-900">
                        <tr>
                            <th class="p-2 text-start">{{ __('reports.date') }}</th>
                            <th class="p-2 text-end">{{ __('reports.occupied') }}</th>
                            <th class="p-2 text-end">{{ __('reports.arrivals') }}</th>
                            <th class="p-2 text-end">{{ __('reports.departures') }}</th>
                            @if ($this->money)<th class="p-2 text-end">{{ __('reports.revenue') }}</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($s['daily'] as $key => $row)
                            <tr wire:key="d-{{ $key }}" class="border-t border-zinc-100 dark:border-zinc-800">
                                <td class="p-2">{{ \App\Support\Format::weekday($row['date']) }} {{ format_date($row['date']) }}</td>
                                <td class="p-2 text-end">{{ format_number($row['occupied']) }}</td>
                                <td class="p-2 text-end">{{ format_number($row['arrivals']) }}</td>
                                <td class="p-2 text-end">{{ format_number($row['departures']) }}</td>
                                @if ($this->money)<td class="p-2 text-end">{{ format_money($this->money['revenue_by_day'][$key] ?? 0) }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <flux:heading class="mb-2 mt-6">{{ __('reports.bookings_in_period') }} ({{ format_number($s['bookings']->count()) }})</flux:heading>
        <div class="grid gap-2">
            @forelse ($s['bookings'] as $b)
                <a wire:key="rb-{{ $b->id }}" href="{{ route('bookings.show', $b) }}" wire:navigate
                   class="grid gap-1 rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700 sm:grid-cols-[8rem_1fr_6rem_auto]">
                    <span class="text-zinc-500">{{ $b->booking_no }}</span>
                    <span class="font-medium">{{ $b->guest->name }} · {{ $b->guest->phone }}</span>
                    <span>{{ $b->rooms->pluck('number')->implode(', ') }}</span>
                    <span>{{ format_date($b->check_in) }} → {{ format_date($b->check_out) }}</span>
                </a>
            @empty
                <flux:text>{{ __('reports.no_bookings') }}</flux:text>
            @endforelse
        </div>
    @endif
</section>

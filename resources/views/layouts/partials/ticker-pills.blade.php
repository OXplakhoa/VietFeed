{{-- The numbers are printed here when the page already has them, as app.js formats them (_renderPill), so the line does
     not move when the script arrives. --}}
@php
    $vfUsd = $ticker['usd']['value'] ?? null;
    $vfSjc = $ticker['sjc']['sell'] ?? null;
    $vfThousands = app()->getLocale() === 'en' ? ',' : '.';
    $vfPrices = [
        'usd' => $vfUsd ? number_format($vfUsd, 0, '', $vfThousands).' ₫' : null,
        'sjc' => $vfSjc ? __(':value tr', ['value' => number_format($vfSjc / 1_000_000, 1, '.', '')]) : null,
    ];
    $vfDeltas = collect($vfPrices)->map(function ($price, $metric) use ($ticker) {
        $pct = (float) ($ticker[$metric]['delta_pct'] ?? 0);

        return $price === null || abs($pct) < 0.005 ? null : sprintf('%+.2f%%', $pct);
    });
@endphp
{{-- USD/VND pill --}}
<button type="button" class="vf-ticker-pill" data-metric="usd" @if(str_starts_with($vfDeltas['usd'] ?? '', '-')) style="--spark-color: var(--accent)" @endif aria-haspopup="dialog" aria-expanded="false" aria-controls="vf-ticker-popover" aria-label="{{ __('Tỷ giá USD/VND') }}">
    <i class="bi bi-currency-dollar vf-ticker-pill__icon"></i>
    <span class="vf-ticker-pill__label">USD</span>
    <span class="vf-ticker-pill__value">@if($vfPrices['usd']){{ $vfPrices['usd'] }}@else<span class="vf-ticker-sk" aria-hidden="true"></span>@endif</span>
    <span class="vf-ticker-pill__delta" @if(! $vfDeltas['usd']) hidden @endif>
        <i class="vf-ticker-arrow bi bi-arrow-{{ str_starts_with($vfDeltas['usd'] ?? '+', '+') ? 'up' : 'down' }}-short"></i>
        <span class="vf-ticker-delta-text">{{ $vfDeltas['usd'] }}</span>
    </span>
    <svg class="vf-ticker-spark" viewBox="0 0 48 20" preserveAspectRatio="none" aria-hidden="true">
        <path class="vf-ticker-spark__static" d="" fill="none" stroke-width="1" pathLength="100"/>
        <path class="vf-ticker-spark__sweep"  d="" fill="none" stroke-width="1.5" pathLength="100"/>
        <circle class="vf-ticker-spark__dot" r="2" cx="48" cy="10"/>
    </svg>
</button>

{{-- SJC Gold pill --}}
<button type="button" class="vf-ticker-pill" data-metric="sjc" @if(str_starts_with($vfDeltas['sjc'] ?? '', '-')) style="--spark-color: var(--accent)" @endif aria-haspopup="dialog" aria-expanded="false" aria-controls="vf-ticker-popover" aria-label="{{ __('Giá vàng SJC') }}">
    <i class="bi bi-gem vf-ticker-pill__icon"></i>
    <span class="vf-ticker-pill__label">SJC</span>
    <span class="vf-ticker-pill__value">@if($vfPrices['sjc']){{ $vfPrices['sjc'] }}@else<span class="vf-ticker-sk" aria-hidden="true"></span>@endif</span>
    <span class="vf-ticker-pill__delta" @if(! $vfDeltas['sjc']) hidden @endif>
        <i class="vf-ticker-arrow bi bi-arrow-{{ str_starts_with($vfDeltas['sjc'] ?? '+', '+') ? 'up' : 'down' }}-short"></i>
        <span class="vf-ticker-delta-text">{{ $vfDeltas['sjc'] }}</span>
    </span>
    <svg class="vf-ticker-spark" viewBox="0 0 48 20" preserveAspectRatio="none" aria-hidden="true">
        <path class="vf-ticker-spark__static" d="" fill="none" stroke-width="1" pathLength="100"/>
        <path class="vf-ticker-spark__sweep"  d="" fill="none" stroke-width="1.5" pathLength="100"/>
        <circle class="vf-ticker-spark__dot" r="2" cx="48" cy="10"/>
    </svg>
</button>

{{-- One front page, set the way that paper sets its own. Limits keep any headline inside its column. --}}
@php
    $isJa = $paper['lang'] === 'ja';
    $title = fn (int $n, int $max): string => isset($paper['articles'][$n])
        ? \Illuminate\Support\Str::limit($paper['articles'][$n]['title'], $isJa ? $max * 2 : $max, '…', preserveWords: ! $isJa) : '';
    $date = $paper['articles'][0]['date'];
    $desk = $paper['articles'][0]['category'] ? __($paper['articles'][0]['category'], [], $paper['lang']) : '';
@endphp
@switch($paper['key'])
    @case('nhk')
        <span class="hoc-pg is-nhk">
            <span class="hoc-cols">
                <b class="hoc-down" style="font-size:1.75em">{{ $title(0, 40) }}</b>
                <span class="hoc-down" style="font-size:1.02em">{{ $title(1, 46) }}</span>
            </span>
            <span class="hoc-side"><strong>{{ $paper['name'] }}</strong><span class="hoc-down">{{ $title(2, 44) }}</span></span>
        </span>
        @break
    @case('asahi')
        <span class="hoc-pg is-asahi">
            <span>
                <b class="hoc-block">{{ $title(1, 27) }}</b>
                <span class="hoc-cols">
                    <b class="hoc-down" style="font-size:1.5em">{{ $title(0, 38) }}</b>
                    <span class="hoc-down" style="font-size:.88em">{{ $title(2, 42) }}</span>
                </span>
            </span>
            <strong class="hoc-down">{{ $paper['name'] }}</strong>
        </span>
        @break
    @case('bbc')
        <span class="hoc-pg is-bbc">
            <span class="hoc-plate"><strong>{{ $paper['name'] }}</strong><span>{{ $date }}</span></span>
            <b class="hoc-big">{{ $title(0, 60) }}</b>
            <span class="hoc-more">{{ $title(1, 90) }}</span>
        </span>
        @break
    @case('the-new-york-times')
        <span class="hoc-pg is-nyt">
            <strong>{{ $paper['name'] }}</strong>
            <span class="hoc-bar"><span>{{ $desk }}</span><span>{{ $date }}</span></span>
            <span class="hoc-two"><span>{{ $title(1, 68) }}</span><b class="hoc-big">{{ $title(0, 60) }}</b></span>
            <span class="hoc-two is-even"><span>{{ $title(2, 68) }}</span><span>{{ $title(3, 68) }}</span></span>
        </span>
        @break
    @case('global-voices')
        <span class="hoc-pg is-gv">
            <strong>{{ $paper['name'] }}</strong>
            <span class="hoc-gv-meta"><span>{{ $date }}</span><span>{{ $desk }}</span></span>
            <span class="hoc-gv-lead">
                <b class="hoc-big">{{ $title(0, 60) }}</b>
                <span class="hoc-gv-col"><b>{{ $title(1, 56) }}</b><span>{{ $title(2, 72) }}</span></span>
            </span>
            <span class="hoc-more">{{ $title(3, 90) }}</span>
        </span>
        @break
    @case('global-voices-ja')
        <span class="hoc-pg is-gv-ja">
            <strong>{{ $paper['name'] }}</strong>
            <span class="hoc-gv-meta"><span>{{ $date }}</span><span>{{ $desk }}</span></span>
            <span class="hoc-cols">
                <b class="hoc-down" style="font-size:1.55em">{{ $title(0, 34) }}</b>
                <span class="hoc-down" style="font-size:1.02em">{{ $title(1, 38) }}</span>
                <span class="hoc-down" style="font-size:.88em">{{ $title(2, 42) }}</span>
            </span>
        </span>
        @break
    @default
        <span class="hoc-pg {{ $isJa ? 'is-jiji' : 'is-guardian' }}">
            <strong>{{ $paper['name'] }}</strong>
            <span class="hoc-bar"><span>{{ $date }}</span><span>{{ $desk }}</span></span>
            <b class="hoc-big">{{ $title(0, $isJa ? 30 : 70) }}</b>
            @if($isJa)
                <span class="hoc-cols"><b class="hoc-down" style="font-size:1.15em">{{ $title(1, 32) }}</b><span class="hoc-down" style="font-size:.86em">{{ $title(2, 43) }}</span></span>
            @else
                <span class="hoc-more">{{ $title(1, 90) }}</span>
            @endif
        </span>
@endswitch

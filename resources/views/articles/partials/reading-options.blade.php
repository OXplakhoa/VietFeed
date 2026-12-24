{{-- "Tùy chỉnh": ready-made reading choices, kept on this device. A tab on the screen's edge that opens under the pointer, a sheet on narrow screens. --}}
@php
    $vfReadGroups = [
        'size' => [__('Cỡ chữ'), ['s' => __('Chữ nhỏ'), 'm' => __('Chữ vừa'), 'l' => __('Chữ lớn')]],
        'gap' => [__('Khoảng cách dòng'), ['s' => __('Dòng sít'), 'm' => __('Dòng vừa'), 'l' => __('Dòng thoáng')]],
    ];
    if ($lang !== 'ja') {
        $vfReadGroups['font'] = [__('Kiểu chữ'), ['serif' => __('Có chân'), 'sans' => __('Không chân')]];
    }
@endphp
<div class="vf-read-col">
    <section class="vf-read" id="vf-read" aria-labelledby="vf-read-h">
        <div class="vf-read__face">
        <button type="button" class="vf-read__tab" data-read-tab aria-expanded="false" aria-controls="vf-read-body" aria-label="{{ __('Tùy chỉnh') }}"><span aria-hidden="true">Aa</span></button>
        <div class="vf-read__body" id="vf-read-body">
        <header class="vf-read__head">
            <h2 id="vf-read-h">{{ __('Tùy chỉnh') }}</h2>
            <kbd aria-hidden="true">A</kbd>
            <button type="button" class="vf-read__done" data-read-close>{{ __('Xong') }}</button>
        </header>
        @foreach($vfReadGroups as $key => [$label, $choices])
            <div class="vf-read__group vf-read__group--{{ $key }}" role="group" aria-label="{{ $label }}" style="--n:{{ count($choices) }}">
                @foreach($choices as $value => $name)
                    <button type="button" data-read="{{ $key }}" data-value="{{ $value }}" aria-pressed="false" @if($key !== 'font') aria-label="{{ $name }}" title="{{ $name }}" @endif>@if($key === 'size')<span aria-hidden="true">A</span>@elseif($key === 'gap')<i aria-hidden="true"></i>@else{{ $name }}@endif</button>
                @endforeach
            </div>
        @endforeach
        <button type="button" class="vf-read__switch vf-read__switch--wide" role="switch" data-read-switch="wide" aria-checked="false" aria-keyshortcuts="F"><span>{{ __('Đọc tập trung') }}</span><kbd aria-hidden="true">F</kbd><i aria-hidden="true"></i></button>
        <button type="button" class="vf-read__switch" role="switch" data-read-switch="focus" aria-checked="false" aria-keyshortcuts="L"><span>{{ __('Sáng đoạn đang đọc') }}</span><kbd aria-hidden="true">L</kbd><i aria-hidden="true"></i></button>
        <button type="button" class="vf-read__switch vf-read__switch--motion" role="switch" data-read-switch="motion" aria-checked="true" aria-keyshortcuts="S"><span>{{ __('Nền chuyển động') }}</span><kbd aria-hidden="true">S</kbd><i aria-hidden="true"></i></button>
        </div>
        </div>
    </section>
</div>
{{-- Before the article is painted, so the text never changes size in front of the reader. --}}
<script>
    try {
        Object.entries(JSON.parse(localStorage.getItem('vf-read') || '{}')).forEach(function (entry) {
            if (/^(size|gap|font|focus|motion|wide)$/.test(entry[0]) && /^[a-z]+$/.test(entry[1])) document.documentElement.setAttribute('data-read-' + entry[0], entry[1]);
        });
    } catch (e) {}
</script>

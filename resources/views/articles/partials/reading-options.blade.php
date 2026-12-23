{{-- "Tùy chỉnh": ready-made reading choices, kept on this device. A side column on a wide screen, a sheet below it. --}}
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
        <header class="vf-read__head">
            <h2 id="vf-read-h">{{ __('Tùy chỉnh') }}</h2>
            <button type="button" class="vf-read__done" data-read-close>{{ __('Xong') }}</button>
        </header>
        @foreach($vfReadGroups as $key => [$label, $choices])
            <div class="vf-read__group vf-read__group--{{ $key }}" role="group" aria-label="{{ $label }}" style="--n:{{ count($choices) }}">
                @foreach($choices as $value => $name)
                    <button type="button" data-read="{{ $key }}" data-value="{{ $value }}" aria-pressed="false" @if($key !== 'font') aria-label="{{ $name }}" title="{{ $name }}" @endif>@if($key === 'size')<span aria-hidden="true">A</span>@elseif($key === 'gap')<i aria-hidden="true"></i>@else{{ $name }}@endif</button>
                @endforeach
            </div>
        @endforeach
        <button type="button" class="vf-read__switch" role="switch" data-read-switch="focus" aria-checked="false"><span>{{ __('Sáng đoạn đang đọc') }}</span><i aria-hidden="true"></i></button>
        <button type="button" class="vf-read__switch vf-read__switch--motion" role="switch" data-read-switch="motion" aria-checked="true"><span>{{ __('Nền chuyển động') }}</span><i aria-hidden="true"></i></button>
    </section>
</div>
{{-- Before the article is painted, so the text never changes size in front of the reader. --}}
<script>
    try {
        Object.entries(JSON.parse(localStorage.getItem('vf-read') || '{}')).forEach(function (entry) {
            if (/^(size|gap|font|focus|motion)$/.test(entry[0]) && /^[a-z]+$/.test(entry[1])) document.documentElement.setAttribute('data-read-' + entry[0], entry[1]);
        });
    } catch (e) {}
</script>

@props(['src', 'sizes', 'alt' => '', 'priority' => false])
@php($srcset = \App\Support\NewsImage::srcset($src))
{{-- `sizes` is the widest the slot gets; for lazy images a browser that knows `auto` measures the slot itself.
     If the smaller copy is not served, the first error drops srcset and the address from the feed is used. --}}
<img src="{{ $src }}"
     @if($srcset)
     srcset="{{ $srcset }}"
     sizes="{{ $priority ? $sizes : 'auto, '.$sizes }}"
     onerror="this.onerror=null;this.removeAttribute('srcset');event.stopImmediatePropagation()"
     @endif
     alt="{{ $alt }}"
     @if($priority) fetchpriority="high" @else loading="lazy" @endif
     decoding="async"
     referrerpolicy="no-referrer">

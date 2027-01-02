{{-- Official Terra logo (same files as terra.rw and the marketplace). variant: dark (for light backgrounds) | light (for navy backgrounds) --}}
@props(['variant' => 'dark', 'size' => 36, 'tagline' => 'Brokerage'])
<span {{ $attributes->merge(['class' => 'terra-logo d-inline-flex align-items-center gap-2']) }}>
    <img src="{{ asset($variant === 'light' ? 'images/logo-light.png' : 'images/logo.png') }}" alt="Terra" height="{{ round($size * 1.35) }}" style="width:auto">
    @if ($tagline)<span class="terra-logo-tag" style="border-left:1px solid {{ $variant === 'light' ? 'rgba(255,255,255,.3)' : 'rgba(25,38,93,.2)' }};padding:.45rem 0 .45rem .65rem">{{ $tagline }}</span>@endif
</span>

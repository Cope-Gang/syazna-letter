@props([
    'id',
    'title',
    'open' => false,
])

<dialog
    id="{{ $id }}"
    class="slide-over-dialog"
    data-slide-over
    data-open="{{ $open ? 'true' : 'false' }}"
    aria-labelledby="{{ $id }}-title"
    {{ $attributes }}
>
    <button class="slide-over-backdrop" type="button" data-slide-over-close aria-label="{{ __('Close panel') }}"></button>
    <section class="slide-over-panel" tabindex="-1">
        <header class="slide-over-header">
            <h2 id="{{ $id }}-title">{{ $title }}</h2>
            <button class="slide-over-close" type="button" data-slide-over-close aria-label="{{ __('Close panel') }}">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>
        <div class="slide-over-content">
            {{ $slot }}
        </div>
        @isset($footer)
            <footer class="slide-over-footer">
                {{ $footer }}
            </footer>
        @endisset
    </section>
</dialog>

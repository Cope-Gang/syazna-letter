@props(['organizations', 'currentOrganization', 'variant'])

@php
    $menuId = $variant.'-organization-switcher-menu';
@endphp

<div class="organization-switcher organization-switcher--{{ $variant }}" data-organization-switcher>
    <button
        class="organization-switcher-trigger"
        type="button"
        aria-label="{{ __('Switch organization') }}"
        aria-expanded="false"
        aria-controls="{{ $menuId }}"
        data-organization-switcher-trigger
    >
        <span>{{ $currentOrganization['name'] }}</span>
        <svg class="organization-switcher-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
            <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </button>

    <div class="organization-switcher-backdrop" data-organization-switcher-backdrop hidden></div>
    <div
        class="organization-switcher-menu"
        id="{{ $menuId }}"
        aria-label="{{ __('Switch organization') }}"
        data-organization-switcher-menu
        hidden
    >
        <div class="organization-switcher-menu-header">
            <div>
                <h2>{{ __('Switch organization') }}</h2>
                <p class="organization-switcher-current">{{ __('Current: :organization', ['organization' => $currentOrganization['name']]) }}</p>
            </div>
            <span class="organization-switcher-count">{{ count($organizations) }}</span>
            <button
                class="organization-switcher-close"
                type="button"
                aria-label="{{ __('Close organization menu') }}"
                data-organization-switcher-close
            >
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                </svg>
            </button>
        </div>

        @if (count($organizations) > 3)
            <label class="organization-switcher-search">
                <span class="sr-only">{{ __('Search organizations') }}</span>
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <circle cx="8.75" cy="8.75" r="5.75" stroke="currentColor" stroke-width="1.5"/>
                    <path d="m13 13 4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                </svg>
                <input type="search" placeholder="{{ __('Search organizations') }}" data-organization-switcher-search>
            </label>
        @endif

        <div class="organization-switcher-options" aria-label="{{ __('Available organizations') }}">
            @foreach ($organizations as $organization)
                @php
                    $isCurrentOrganization = $organization['id'] === $currentOrganization['id'];
                @endphp
                <form
                    method="post"
                    action="{{ route('organizations.switch') }}"
                    data-organization-switcher-option
                    data-organization-name="{{ mb_strtolower($organization['name']) }}"
                >
                    @csrf
                    <input type="hidden" name="organization_id" value="{{ $organization['id'] }}">
                    <input type="hidden" name="redirect" value="{{ request()->getRequestUri() }}">
                    <button
                        class="organization-switcher-option {{ $isCurrentOrganization ? 'is-current' : '' }}"
                        type="submit"
                        @if ($isCurrentOrganization) aria-current="true" @endif
                    >
                        <span>{{ $organization['name'] }}</span>
                        @if ($isCurrentOrganization)
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        @endif
                    </button>
                </form>
            @endforeach
            <p class="organization-switcher-empty" data-organization-switcher-empty hidden>{{ __('No organizations match your search.') }}</p>
        </div>
    </div>
</div>

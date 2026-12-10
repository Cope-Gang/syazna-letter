@extends('layouts.letter')

@section('title', __('Activity log'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('ADMINISTRATION') }}</span>
        <h1>{{ __('Activity log') }}</h1>
        <p>{{ __('Recent recorded actions for :organization.', ['organization' => $identity['organization']['name']]) }}</p>
    </div>
</section>

<form class="filter-panel activity-filter-panel" method="get" action="{{ route('admin.activity') }}">
    <div class="filter-search">
        <label class="sr-only" for="activity-search">{{ __('Search activity actions') }}</label>
        <input class="form-input" id="activity-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('Search recorded actions') }}">
    </div>
    <label class="sr-only" for="activity-scope">{{ __('Filter by scope') }}</label>
    <select class="form-input" id="activity-scope" name="scope">
        <option value="">{{ __('All scopes') }}</option>
        <option value="organization" @selected(($filters['scope'] ?? '') === 'organization')>{{ __('Organization-wide') }}</option>
        @foreach ($subOrganizations as $subOrganization)
            <option value="{{ $subOrganization->id }}" @selected(($filters['scope'] ?? '') === $subOrganization->id)>
                {{ $subOrganization->name }}{{ $subOrganization->status === 'active' ? '' : ' ('.__('Inactive').')' }}
            </option>
        @endforeach
    </select>
    <a class="secondary-button filter-reset" href="{{ route('admin.activity') }}">{{ __('Reset filters') }}</a>
</form>

<section class="data-card">
    @if ($activity->isEmpty())
        <div class="empty-state page-empty-state">
            <h2>{{ __('No activity recorded') }}</h2>
            <p>{{ __('Organization-scoped Letter actions will appear here as teams use the workspace.') }}</p>
        </div>
    @else
        <div class="data-card-toolbar">
            <span>{{ number_format($activity->total()) }} {{ trans_choice('{1} event|[2,*] events', $activity->total()) }}</span>
        </div>
        <div class="table-scroll">
            <table class="workspace-table activity-table">
                <thead>
                    <tr>
                        <th>{{ __('Action') }}</th>
                        <th>{{ __('Performed by') }}</th>
                        <th>{{ __('Record') }}</th>
                        <th>{{ __('Scope') }}</th>
                        <th>{{ __('Date and time') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($activity as $event)
                        <tr>
                            <td class="activity-action-cell">
                                <strong>{{ __((string) str($event->action)->replace('.', ' ')->replace('_', ' ')->title()) }}</strong>
                                <small>{{ __('Audit ID') }}: <code>{{ $event->id }}</code></small>
                            </td>
                            <td class="activity-actor-cell">
                                <strong>{{ $event->actor_name ?? __('System / unavailable') }}</strong>
                                @if ($event->actor_email)
                                    <small>{{ $event->actor_email }}</small>
                                @endif
                                @if ($event->actor_user_id)
                                    <small>{{ __('Account ID') }}: <code>{{ $event->actor_user_id }}</code></small>
                                @endif
                            </td>
                            <td class="activity-record-cell">
                                <strong>{{ $event->subject_name ?: $event->subject_type_label }}</strong>
                                <small>{{ $event->subject_type_label }} · {{ __('Record ID') }}: <code>{{ $event->subject_id ?? '—' }}</code></small>
                                @if ($event->template_title && $event->subject_type !== \App\Models\LetterTemplate::class)
                                    <small>{{ __('Template') }}: {{ $event->template_title }}@if ($event->template_version_no) · {{ __('Version') }} {{ $event->template_version_no }}@endif</small>
                                @endif
                                @if ($event->letter_type_name)
                                    <small>{{ __('Letter type') }}: {{ $event->letter_type_name }}</small>
                                @endif
                                @if ($event->recipient_name)
                                    <small>{{ __('Recipient') }}: {{ $event->recipient_name }}</small>
                                @endif
                                @if ($event->generated_output_format)
                                    <small>{{ __('Output format') }}: {{ strtoupper($event->generated_output_format) }}</small>
                                @endif
                            </td>
                            <td>{{ $event->scope_name }}</td>
                            <td class="activity-time-cell">
                                <time datetime="{{ $event->created_at?->toIso8601String() }}">{{ $event->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</time>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="table-pagination">{{ $activity->links() }}</div>
    @endif
</section>
@endsection

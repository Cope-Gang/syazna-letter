<form
        id="department-form"
        class="settings-form"
        method="post"
        action="{{ $department ? route('admin.departments.update', $department->id) : route('admin.departments.store') }}"
    >
        @csrf
        @if ($department)
            @method('put')
        @endif

        <div class="form-field">
            <label for="department-owner">{{ __('Owner') }}</label>
            <select class="form-input" id="department-owner" name="sub_organization_id">
                <option value="">{{ __('Organization') }} · {{ $identity['organization']['name'] }}</option>
                @foreach ($subOrganizations as $subOrganization)
                    <option value="{{ $subOrganization->id }}" @selected(old('sub_organization_id', $department?->sub_organization_id) === $subOrganization->id)>
                        {{ $subOrganization->name }}
                    </option>
                @endforeach
            </select>
            @error('sub_organization_id')
                <span class="field-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="form-field">
            <label for="department-name">{{ __('Department name') }}</label>
            <input class="form-input" id="department-name" name="name" value="{{ old('name', $department?->name) }}" maxlength="255" required>
            @error('name')
                <span class="field-error">{{ $message }}</span>
            @enderror
        </div>

    </form>

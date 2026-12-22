{{-- Input of the login pages (layouts/guest): label, show/hide for passwords, error text --}}
@props(['name', 'label', 'type' => 'text', 'value' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <div class="field-box">
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if($type !== 'password') value="{{ $value }}" @endif
            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
            {{ $attributes->class(['has-toggle' => $type === 'password']) }}>
        @if($type === 'password')
            <button type="button" class="field-toggle" aria-controls="{{ $name }}" aria-label="Show password">Show</button>
        @endif
    </div>
    @error($name)<p class="field-error" id="{{ $name }}-error">{{ $message }}</p>@enderror
</div>

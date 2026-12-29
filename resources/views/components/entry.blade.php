@props(['field', 'label', 'issue' => null, 'money' => false, 'numeric' => false])
<label class="field">
    <span>{{ $label }}</span>
    <span class="control">
        @if($money)<span class="prefix">Rp</span>@endif
        <input type="text" wire:model.live.debounce.350ms="draft.{{ $field }}" name="{{ $field }}"
            @if($money || $numeric) inputmode="numeric" @endif
            @if($issue) aria-invalid="true" aria-describedby="error-{{ $field }}" @endif
            {{ $attributes }}>
    </span>
    @if($issue)<span class="problem" id="error-{{ $field }}">{{ $issue }}</span>@endif
</label>

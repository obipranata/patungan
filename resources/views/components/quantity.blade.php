@props(['field', 'label', 'max', 'min' => 0])
<div class="quantity" x-data>
    <button type="button" aria-label="Kurangi {{ $label }}"
        x-bind:disabled="Number($wire.$get('{{ $field }}')) <= {{ $min }}"
        x-on:click="$refs.amount.stepDown(); $refs.amount.dispatchEvent(new Event('input', { bubbles: true }))">−</button>
    <input x-ref="amount" type="number" inputmode="numeric" aria-label="{{ $label }}"
        min="{{ $min }}" max="{{ $max }}" wire:model.live.debounce.200ms="{{ $field }}">
    <button type="button" aria-label="Tambah {{ $label }}"
        x-bind:disabled="Number($wire.$get('{{ $field }}')) >= {{ $max }}"
        x-on:click="$refs.amount.stepUp(); $refs.amount.dispatchEvent(new Event('input', { bubbles: true }))">+</button>
</div>

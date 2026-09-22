{{-- Instruksi bayar dari Tripay (transaction/create → data.instructions).
     Langkahnya berisi markup <b> dari Tripay: semua di-escape, lalu hanya
     <b></b> yang dikembalikan. --}}
@php
    $steps = collect($instructions)->filter(fn($group) => is_array($group) && !empty($group['steps']));
@endphp

@if ($steps->count() === 1)
    <ol class="ag-pay-steps">
        @foreach ($steps->first()['steps'] as $step)
            <li>{!! str_replace(['&lt;b&gt;', '&lt;/b&gt;'], ['<b>', '</b>'], e($step)) !!}</li>
        @endforeach
    </ol>
@else
    @foreach ($steps as $group)
        <details class="ag-pay-howto" @if ($loop->first) open @endif>
            <summary>{{ $group['title'] ?? 'Cara bayar' }}</summary>
            <ol class="ag-pay-steps">
                @foreach ($group['steps'] as $step)
                    <li>{!! str_replace(['&lt;b&gt;', '&lt;/b&gt;'], ['<b>', '</b>'], e($step)) !!}</li>
                @endforeach
            </ol>
        </details>
    @endforeach
@endif

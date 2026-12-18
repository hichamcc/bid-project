{{-- Proposal column content on the list: latest entry on one line, then an "add" prompt (always shown). --}}
@if($proposal->latestNote)
    @php $latest = $proposal->latestNote; @endphp
    <span class="cell-truncate" style="max-width: 20rem;" title="{{ $latest->summary() }}">
        <span class="text-gray-500 text-xs">
            {{ $latest->user?->name ?? 'Deleted user' }},
            {{ $latest->created_at->format('M d g:i A') }}:
        </span>
        {{ $latest->summary() }}
    </span>
    @if($latest->files->isNotEmpty())
        <span class="text-xs text-gray-500" title="{{ $latest->files->count() }} file(s)">📎{{ $latest->files->count() }}</span>
    @endif
    @if($proposal->notes_count > 1)
        <span class="text-xs text-gray-400">+{{ $proposal->notes_count - 1 }} more</span>
    @endif
    <br>
@endif
<span class="text-xs text-blue-600">+ Add</span>

{{-- Proposal column content on the list: latest entry on one line, then an "add" prompt (always shown). --}}
@if($proposal->latestNote)
    @php $latest = $proposal->latestNote; @endphp
    {{-- Author and time are shown in the popup only. --}}
    <span class="cell-truncate" style="max-width: 20rem;" title="{{ $latest->summary() }}">{{ $latest->summary() }}</span>
    @if($latest->files->isNotEmpty())
        <span class="text-xs text-gray-500" title="{{ $latest->files->count() }} file(s)">📎{{ $latest->files->count() }}</span>
    @endif
    @if($proposal->notes_count > 1)
        <span class="text-xs text-gray-400">+{{ $proposal->notes_count - 1 }} more</span>
    @endif
    <br>
@endif
<span class="text-xs text-blue-600">+ Add</span>

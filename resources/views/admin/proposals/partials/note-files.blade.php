{{-- Files attached to one proposal entry (popup and details page). --}}
@if($note->files->isNotEmpty())
    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1">
        @foreach($note->files as $file)
            <a href="{{ route('admin.proposals.notes.files.show', [$note->proposal_id, $note, $file]) }}"
               target="_blank" rel="noopener"
               class="text-xs text-blue-600 hover:underline break-all">📎 {{ $file->name }}</a>
            <span class="text-xs text-gray-400 -ml-2">({{ $file->sizeForHumans() }})</span>
        @endforeach
    </div>
@endif

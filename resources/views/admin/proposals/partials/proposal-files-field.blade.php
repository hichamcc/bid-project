{{-- "Proposal Files" on the create / edit forms. On edit ($proposal given) it lists the files
     already attached (newest first); new picks are saved as a new entry in the Proposal column.
     Removing files is done from the Proposal column popup. --}}
@php
    $existingFiles = isset($proposal)
        ? $proposal->notes->sortByDesc('created_at')->flatMap(fn ($note) => $note->files->map(fn ($file) => [$note, $file]))
        : collect();
@endphp
<div class="mb-6">
    <label for="proposal_files" class="block text-sm font-medium text-gray-700 mb-2">
        Proposal Files
    </label>

    @if($existingFiles->isNotEmpty())
        <ul class="mb-3 space-y-1">
            @foreach($existingFiles as [$note, $file])
                <li class="text-sm">
                    <a href="{{ route('admin.proposals.notes.files.show', [$proposal, $note, $file]) }}"
                       target="_blank" rel="noopener"
                       class="text-blue-600 hover:underline break-all">📎 {{ $file->name }}</a>
                    <span class="text-xs text-gray-400">({{ $file->sizeForHumans() }}) · {{ $note->created_at->format('M d, Y') }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    <input type="file"
           id="proposal_files"
           name="proposal_files[]"
           multiple
           accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.eml,.msg"
           class="w-full text-sm text-gray-600 file:mr-2 file:py-1 file:px-3 file:rounded file:border-0 file:text-sm file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200">
    <p class="mt-1 text-xs text-gray-500">
        {{ isset($proposal) ? 'Add more files (e.g. a revised proposal). ' : '' }}PDF, Word, Excel, images or emails — up to 10 files, 20 MB each.
    </p>
    @foreach(['proposal_files', 'proposal_files.*'] as $field)
        @error($field)
            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
        @enderror
    @endforeach
    {{-- Browsers can't keep picked files across a failed submit. --}}
    @if($errors->any() || session('error'))
        <p class="mt-1 text-sm text-amber-600">If you picked files, please choose them again.</p>
    @endif
</div>

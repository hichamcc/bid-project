<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\ProposalNote;
use App\Models\ProposalNoteFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Append-only proposal entries (text and/or files); each records its author and timestamp.
 * AJAX requests (the popup on the list) get the re-rendered thread back;
 * normal form posts (the show page) redirect back.
 */
class ProposalNoteController extends Controller
{
    public function index(Proposal $proposal)
    {
        return $this->thread($proposal);
    }

    public function store(Request $request, Proposal $proposal)
    {
        $validator = Validator::make($request->all(), [
            'body'    => 'nullable|string|max:5000|required_without:files',
            'files'   => 'nullable|array|max:10',
            'files.*' => 'file|mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,eml,msg|max:20480',
        ], [
            'body.required_without' => 'Add some text or attach a file.',
            'files.*.mimes'         => 'Files must be PDF, Word, Excel, images or emails (.eml/.msg).',
            'files.*.max'           => 'Each file must be 20 MB or smaller.',
            'files.*.uploaded'      => 'A file failed to upload (it may be too large).',
        ]);

        if ($validator->fails()) {
            // The popup shows this message in an alert.
            if ($request->ajax()) {
                return response()->json(['message' => $validator->errors()->first()], 422);
            }
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $stored = [];
        try {
            DB::transaction(function () use ($request, $proposal, &$stored) {
                $note = $proposal->notes()->create([
                    'user_id' => Auth::id(),
                    'body'    => trim((string) $request->input('body')) ?: null,
                ]);

                foreach ((array) $request->file('files', []) as $file) {
                    $path = $file->store("proposal-files/{$proposal->id}", ProposalNoteFile::DISK);
                    $stored[] = $path;
                    $note->files()->create([
                        'path' => $path,
                        'name' => $file->getClientOriginalName(),
                        'size' => $file->getSize(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk(ProposalNoteFile::DISK)->delete($stored);
            throw $e;
        }

        return $this->notesResponse($request, $proposal, 'Added.');
    }

    public function destroy(Request $request, Proposal $proposal, ProposalNote $note)
    {
        if ($note->proposal_id !== $proposal->id) {
            abort(404);
        }

        if (!$note->editableBy(Auth::user())) {
            abort(403);
        }

        $note->delete();

        return $this->notesResponse($request, $proposal, 'Deleted.');
    }

    /**
     * Open an attached file (inline for PDFs/images, download for the rest).
     */
    public function file(Proposal $proposal, ProposalNote $note, ProposalNoteFile $file)
    {
        if ($note->proposal_id !== $proposal->id || $file->proposal_note_id !== $note->id) {
            abort(404);
        }

        $disk = Storage::disk(ProposalNoteFile::DISK);
        if (!$disk->exists($file->path)) {
            abort(404);
        }

        return $disk->response($file->path, $file->name);
    }

    private function notesResponse(Request $request, Proposal $proposal, string $message)
    {
        if ($request->ajax()) {
            return $this->thread($proposal);
        }

        return redirect()->back()->with('success', $message);
    }

    private function thread(Proposal $proposal)
    {
        $proposal->load(['notes.user', 'notes.files', 'latestNote.user', 'latestNote.files'])->loadCount('notes');

        return view('admin.proposals.partials.notes-thread', compact('proposal'));
    }
}

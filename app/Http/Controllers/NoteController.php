<?php

namespace App\Http\Controllers;

use App\Enums\NoteVisibility;
use App\Models\Note;
use App\Models\NoteAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NoteController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $scope = $request->string('scope', 'mine')->toString();
        $tag = $request->string('tag')->trim()->toString();
        $search = $request->string('q')->trim()->toString();
        $isArchived = $request->boolean('archived', false);
        $isPinnedOnly = $request->boolean('pinned', false);

        $query = Note::query()->with(['user', 'attachments']);

        // Scope filter
        if ($scope === 'team') {
            $query->where('visibility', NoteVisibility::TEAM->value);
        } elseif ($scope === 'all') {
            $query->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere('visibility', NoteVisibility::TEAM->value);
            });
        } else {
            // Default 'mine'
            $query->where('user_id', $user->id);
        }

        // Archive status
        if ($isArchived) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        // Pinned only filter
        if ($isPinnedOnly) {
            $query->where('is_pinned', true);
        }

        // Tag filter
        if ($tag !== '') {
            $query->whereJsonContains('tags', $tag);
        }

        // Search filter
        if ($search !== '') {
            $query->where('content', 'like', '%'.$search.'%');
        }

        $notes = $query->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->get();

        // Get dynamic tag list with count
        $accessibleNotes = Note::query()
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere('visibility', NoteVisibility::TEAM->value);
            })
            ->whereNull('archived_at')
            ->get(['tags']);

        $allTags = $accessibleNotes
            ->pluck('tags')
            ->filter()
            ->flatten()
            ->countBy()
            ->map(fn (int $count, string $tagName): array => [
                'name' => $tagName,
                'count' => $count,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();

        $counts = [
            'mine' => Note::query()->where('user_id', $user->id)->whereNull('archived_at')->count(),
            'team' => Note::query()->where('visibility', NoteVisibility::TEAM->value)->whereNull('archived_at')->count(),
            'pinned' => Note::query()->where('user_id', $user->id)->where('is_pinned', true)->whereNull('archived_at')->count(),
            'archived' => Note::query()->where('user_id', $user->id)->whereNotNull('archived_at')->count(),
        ];

        $notesPayload = $notes->map(fn (Note $note): array => $note->toPayload($user))->values()->all();

        if ($request->wantsJson()) {
            return response()->json([
                'notes' => $notesPayload,
                'tags' => $allTags,
                'counts' => $counts,
            ]);
        }

        return view('notes.index', [
            'config' => [
                'csrf' => csrf_token(),
                'notesUrl' => route('notes.index'),
                'notesStore' => route('notes.store'),
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                ],
                'initialNotes' => $notesPayload,
                'initialTags' => $allTags,
                'counts' => $counts,
                'visibilities' => [
                    ['value' => NoteVisibility::PRIVATE->value, 'label' => NoteVisibility::PRIVATE->label()],
                    ['value' => NoteVisibility::TEAM->value, 'label' => NoteVisibility::TEAM->label()],
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:50000'],
            'visibility' => ['required', Rule::enum(NoteVisibility::class)],
            'is_pinned' => ['boolean'],
            'attachments.*' => ['nullable', 'file', 'max:10240'],
        ]);

        $user = $request->user();

        $note = DB::transaction(function () use ($validated, $user, $request): Note {
            $note = Note::create([
                'user_id' => $user->id,
                'content' => $validated['content'],
                'visibility' => $validated['visibility'],
                'is_pinned' => $validated['is_pinned'] ?? false,
                'tags' => Note::extractTags($validated['content']),
            ]);

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    if ($file->isValid()) {
                        $path = $file->store('note-attachments', 'public');
                        $note->attachments()->create([
                            'uploaded_by' => $user->id,
                            'disk' => 'public',
                            'file_path' => $path,
                            'file_name' => $file->getClientOriginalName(),
                            'file_size' => $file->getSize(),
                            'mime_type' => $file->getClientMimeType(),
                        ]);
                    }
                }
            }

            return $note;
        });

        return response()->json([
            'success' => true,
            'note' => $note->fresh(['user', 'attachments'])->toPayload($user),
        ], 201);
    }

    public function update(Request $request, Note $note): JsonResponse
    {
        abort_unless((int) $note->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:50000'],
            'visibility' => ['required', Rule::enum(NoteVisibility::class)],
        ]);

        $note->update([
            'content' => $validated['content'],
            'visibility' => $validated['visibility'],
            'tags' => Note::extractTags($validated['content']),
        ]);

        return response()->json([
            'success' => true,
            'note' => $note->fresh(['user', 'attachments'])->toPayload($request->user()),
        ]);
    }

    public function destroy(Request $request, Note $note): JsonResponse
    {
        abort_unless((int) $note->user_id === (int) $request->user()->id, 403);

        DB::transaction(function () use ($note): void {
            foreach ($note->attachments as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->file_path);
            }

            $note->delete();
        });

        return response()->json([
            'success' => true,
        ]);
    }

    public function togglePin(Request $request, Note $note): JsonResponse
    {
        abort_unless((int) $note->user_id === (int) $request->user()->id, 403);

        $note->update([
            'is_pinned' => ! $note->is_pinned,
        ]);

        return response()->json([
            'success' => true,
            'is_pinned' => $note->is_pinned,
        ]);
    }

    public function toggleArchive(Request $request, Note $note): JsonResponse
    {
        abort_unless((int) $note->user_id === (int) $request->user()->id, 403);

        $note->update([
            'archived_at' => $note->archived_at ? null : now(),
        ]);

        return response()->json([
            'success' => true,
            'is_archived' => $note->archived_at !== null,
        ]);
    }

    public function destroyAttachment(Request $request, Note $note, NoteAttachment $attachment): JsonResponse
    {
        abort_unless((int) $note->user_id === (int) $request->user()->id, 403);
        abort_unless((int) $attachment->note_id === (int) $note->id, 404);

        Storage::disk($attachment->disk)->delete($attachment->file_path);
        $attachment->delete();

        return response()->json([
            'success' => true,
        ]);
    }
}

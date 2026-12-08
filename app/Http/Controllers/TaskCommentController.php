<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class TaskCommentController extends Controller
{
    public function index(Request $request, Project $project, Task $task): JsonResponse
    {
        $this->ensureTaskBelongsToProject($project, $task);

        return response()->json([
            'comments' => $this->comments($task, $request),
            'activities' => $this->activities($task),
        ]);
    }

    public function store(Request $request, Project $project, Task $task): JsonResponse
    {
        $this->ensureTaskBelongsToProject($project, $task);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $task->comments()->create([
            'user_id' => $request->user()->id,
            'body' => trim($validated['body']),
        ]);

        $task->recordActivity('comment_added', $request->user()->id, [
            'title' => $task->title,
        ]);

        return response()->json([
            'success' => true,
            'comments' => $this->comments($task, $request),
            'activities' => $this->activities($task),
        ]);
    }

    public function destroy(Request $request, Project $project, Task $task, TaskComment $comment): JsonResponse
    {
        $this->ensureTaskBelongsToProject($project, $task);
        abort_unless((int) $comment->task_id === (int) $task->id, 404);
        abort_unless((int) $comment->user_id === (int) $request->user()->id, 403);

        $comment->delete();

        $task->recordActivity('comment_deleted', $request->user()->id, [
            'title' => $task->title,
        ]);

        return response()->json([
            'success' => true,
            'comments' => $this->comments($task, $request),
            'activities' => $this->activities($task),
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function comments(Task $task, Request $request): Collection
    {
        return $task->comments()
            ->with('user')
            ->oldest()
            ->get()
            ->map(fn (TaskComment $comment): array => $comment->toPayload($request->user()))
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function activities(Task $task): Collection
    {
        return $task->activities()
            ->with('user')
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn ($activity): array => $activity->toPayload())
            ->values();
    }

    private function ensureTaskBelongsToProject(Project $project, Task $task): void
    {
        abort_unless((int) $task->project_id === (int) $project->id, 404);
    }
}

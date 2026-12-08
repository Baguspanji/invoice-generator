<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('chunk upload dapat merakit file dan dipakai sebagai lampiran task', function () {
    Storage::fake('public');
    Storage::fake('local');

    $user = User::factory()->create();
    $project = Project::factory()->create();
    $group = TaskGroup::factory()->create(['project_id' => $project->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'task_group_id' => $group->id,
    ]);

    $content = str_repeat('A', 1024).str_repeat('B', 1024);
    $chunk1 = UploadedFile::fake()->createWithContent('video.mp4', substr($content, 0, 1024));
    $chunk2 = UploadedFile::fake()->createWithContent('video.mp4', substr($content, 1024));

    $uploadId = 'test-upload-123';

    $this->actingAs($user)->post(route('uploads.chunks.store'), [
        'upload_id' => $uploadId,
        'chunk_index' => 0,
        'total_chunks' => 2,
        'file_name' => 'video.mp4',
        'chunk' => $chunk1,
    ])->assertOk()->assertJson(['completed' => false]);

    $response = $this->actingAs($user)->post(route('uploads.chunks.store'), [
        'upload_id' => $uploadId,
        'chunk_index' => 1,
        'total_chunks' => 2,
        'file_name' => 'video.mp4',
        'chunk' => $chunk2,
    ])->assertOk()->assertJson(['completed' => true]);

    $payload = $response->json();
    expect($payload['file_path'])->toStartWith('task-attachments/');
    Storage::disk('public')->assertExists($payload['file_path']);

    $this->actingAs($user)->put(route('projects.tasks.update', [$project, $task]), [
        'title' => $task->title,
        'uploaded_attachments' => [[
            'file_name' => $payload['file_name'],
            'file_path' => $payload['file_path'],
            'file_size' => $payload['file_size'],
            'mime_type' => $payload['mime_type'],
        ]],
    ])->assertRedirect(route('projects.show', $project));

    $task->refresh();
    expect($task->attachments)->toHaveCount(1);
    expect($task->attachments->first()->file_name)->toBe('video.mp4');
});

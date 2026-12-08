<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('user dapat menambah dan melihat komentar task beserta aktivitas', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $group = TaskGroup::factory()->create(['project_id' => $project->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'task_group_id' => $group->id,
        'title' => 'Task Komentar',
    ]);

    $this->actingAs($user)
        ->postJson(route('projects.tasks.comments.store', [$project, $task]), [
            'body' => 'Komentar pertama',
        ])
        ->assertOk()
        ->assertJsonPath('comments.0.body', 'Komentar pertama')
        ->assertJsonPath('comments.0.user_name', $user->name);

    $comment = TaskComment::query()->first();
    expect($comment)->not->toBeNull();
    expect($comment->task_id)->toBe($task->id);
    expect($comment->body)->toBe('Komentar pertama');

    $this->actingAs($user)
        ->getJson(route('projects.tasks.comments.index', [$project, $task]))
        ->assertOk()
        ->assertJsonCount(1, 'comments')
        ->assertJsonPath('activities.0.action', 'comment_added');
});

test('user hanya bisa menghapus komentarnya sendiri', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $project = Project::factory()->create();
    $group = TaskGroup::factory()->create(['project_id' => $project->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'task_group_id' => $group->id,
    ]);
    $comment = TaskComment::factory()->create([
        'task_id' => $task->id,
        'user_id' => $owner->id,
        'body' => 'Milik owner',
    ]);

    $this->actingAs($other)
        ->deleteJson(route('projects.tasks.comments.destroy', [$project, $task, $comment]))
        ->assertForbidden();

    expect(TaskComment::query()->count())->toBe(1);

    $this->actingAs($owner)
        ->deleteJson(route('projects.tasks.comments.destroy', [$project, $task, $comment]))
        ->assertOk()
        ->assertJsonCount(0, 'comments');

    expect(TaskComment::query()->count())->toBe(0);
});

test('membuat memperbarui dan memindahkan task mencatat aktivitas', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $todo = TaskGroup::factory()->create(['project_id' => $project->id, 'name' => 'Todo']);
    $done = TaskGroup::factory()->create(['project_id' => $project->id, 'name' => 'Done']);

    $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'task_group_id' => $todo->id,
        'title' => 'Task Aktivitas',
    ])->assertRedirect();

    $task = Task::query()->where('title', 'Task Aktivitas')->firstOrFail();

    $this->actingAs($user)->put(route('projects.tasks.update', [$project, $task]), [
        'title' => 'Task Aktivitas Updated',
    ])->assertRedirect();

    $this->actingAs($user)->postJson(route('projects.tasks.move', $project), [
        'task_id' => $task->id,
        'task_group_id' => $done->id,
        'order_column' => 1,
    ])->assertOk();

    $actions = $task->fresh()->activities()->pluck('action')->all();

    expect($actions)->toContain('created');
    expect($actions)->toContain('updated');
    expect($actions)->toContain('moved');
});

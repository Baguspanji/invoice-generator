<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('task dapat dibuat dan diperbarui dengan due date', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $group = TaskGroup::factory()->create(['project_id' => $project->id]);

    $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'task_group_id' => $group->id,
        'title' => 'Task dengan due date',
        'due_date' => '2026-12-20',
    ])->assertRedirect(route('projects.show', $project));

    $task = Task::query()->where('title', 'Task dengan due date')->firstOrFail();
    expect($task->due_date?->toDateString())->toBe('2026-12-20');

    $this->actingAs($user)->put(route('projects.tasks.update', [$project, $task]), [
        'title' => 'Task dengan due date',
        'due_date' => '2026-12-25',
    ])->assertRedirect(route('projects.show', $project));

    expect($task->refresh()->due_date?->toDateString())->toBe('2026-12-25');
});

test('halaman kalender menampilkan task berdasarkan due date', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['name' => 'Project Kalender']);
    $group = TaskGroup::factory()->create(['project_id' => $project->id]);

    Task::factory()->create([
        'project_id' => $project->id,
        'task_group_id' => $group->id,
        'title' => 'Task Deadline Desember',
        'due_date' => '2026-12-15',
    ]);

    $this->actingAs($user)
        ->get(route('reports.calendar', ['month' => 12, 'year' => 2026]))
        ->assertOk()
        ->assertSee('Kalender Task')
        ->assertSee('Task Deadline Desember')
        ->assertSee('Project Kalender');
});

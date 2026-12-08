<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskGroup;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('pengguna dapat melihat laporan timesheet', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['name' => 'Project Alpha']);
    $group = TaskGroup::factory()->create(['project_id' => $project->id]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'task_group_id' => $group->id,
        'title' => 'Implementasi API',
    ]);

    TimeLog::factory()->create([
        'task_id' => $task->id,
        'user_id' => $user->id,
        'minutes' => 90,
        'created_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('reports.timesheet', [
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->endOfMonth()->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('Timesheet')
        ->assertSee('Project Alpha')
        ->assertSee('Implementasi API')
        ->assertSee('90 mnt');
});

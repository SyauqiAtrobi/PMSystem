<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\DailyTask;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\ScenarioTestCase;

class TaskPageTest extends ScenarioTestCase
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function assign(User $assignee, array $data = []): TestResponse
    {
        return $this->send('POST', route('daily-tasks.store'), $data + [
            'title' => 'Potong kain', 'assignee_id' => $assignee->id, 'task_date' => $this->today(), 'priority' => 'normal',
        ]);
    }

    private function task(User $assignee): DailyTask
    {
        return DailyTask::query()->findOrFail($this->assign($assignee)->assertCreated()->json('data.id'));
    }

    public function test_staff_opens_my_tasks_without_manager_controls(): void
    {
        $this->get(route('daily-tasks.index'))->assertOk()
            ->assertSee('id="tasks-saya"', false)->assertSee('id="tasks-semua"', false)->assertSee('id="task-form"', false)
            ->assertDontSee('onclick=', false);

        $this->actingAs($this->userWithRole(RoleName::Staff));
        $this->get(route('daily-tasks.index', ['tab' => 'semua']))->assertOk()
            ->assertSee('id="tasks-saya"', false)->assertDontSee('id="tasks-semua"', false)
            ->assertDontSee('id="task-form"', false)->assertDontSee('data-task-create', false)
            ->assertDontSee($this->owner->name);
    }

    public function test_deadline_is_returned_and_overdue_is_marked(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $this->assign($staff, ['deadline' => now()->addHour()->format('Y-m-d\TH:i')])->assertCreated();
        $this->assign($staff, ['deadline' => now()->subDay()->format('Y-m-d\TH:i')])->assertStatus(422)->assertJsonValidationErrors('deadline');
        $row = fn () => $this->getJson(route('daily-tasks.data'))->assertOk()->json('data.items.0');

        $this->assertSame(now()->addHour()->format('Y-m-d H:i:00'), $row()['deadline']);
        $this->assertFalse($row()['overdue']);
        $this->travel(2)->hours();
        $this->assertTrue($row()['overdue']);
    }

    public function test_progress_follows_status(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $task = $this->task($staff);
        $update = fn (array $data) => $this->send('PATCH', route('daily-tasks.progress', $task), $data);

        $this->actingAs($staff);
        $update(['status' => 'dikerjakan', 'progress' => 100])->assertStatus(422)->assertJsonValidationErrors('progress');
        $update(['status' => 'dikerjakan', 'progress' => 60])->assertOk()->assertJsonPath('data.progress', 60);
        $update(['status' => 'belum_dikerjakan', 'progress' => 60])->assertOk()->assertJsonPath('data.progress', 0);
        $update(['status' => 'selesai'])->assertOk()->assertJsonPath('data.progress', 100);
        $update(['status' => 'dikerjakan'])->assertStatus(422)->assertJsonValidationErrors('status');

        $this->actingAs($this->owner);
        $update(['status' => 'dikerjakan'])->assertOk()->assertJsonPath('data.progress', 0);
    }

    public function test_staff_cannot_change_title_assignee_deadline_or_delete(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $task = $this->task($staff);
        $this->actingAs($staff);

        $this->getJson(route('daily-tasks.show', $task))->assertOk()
            ->assertJsonPath('data.task.can_manage', false)->assertJsonPath('data.task.can_update', true);
        $this->send('PUT', route('daily-tasks.update', $task), [
            'title' => 'Lain', 'assignee_id' => $staff->id, 'task_date' => $this->today(), 'priority' => 'normal',
        ])->assertForbidden();
        $this->send('DELETE', route('daily-tasks.destroy', $task))->assertForbidden();
        $this->assertSame('Potong kain', $task->fresh()->title);

        $this->actingAs($this->owner)->send('DELETE', route('daily-tasks.destroy', $task))->assertOk();
        $this->assertSoftDeleted($task);
        $this->assertDatabaseHas('activity_logs', ['event' => 'task.deleted', 'subject_id' => $task->id]);
    }

    public function test_assignee_must_be_active_member_of_the_project(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $project = ['project_id' => $this->project->id];

        $this->assign($staff, $project)->assertStatus(422)->assertJsonValidationErrors('assignee_id');
        $this->addMember($staff);
        $this->assign($staff, $project)->assertCreated();
        $staff->update(['is_active' => false]);
        $this->assign($staff, $project)->assertStatus(422)->assertJsonValidationErrors('assignee_id');
    }

    public function test_task_managers_only_reach_visible_projects(): void
    {
        $member = $this->addMember($this->userWithRole(RoleName::Staff));
        $id = $this->assign($member, ['project_id' => $this->project->id])->assertCreated()->json('data.id');
        $this->assign($member)->assertCreated();
        $this->actingAs($this->userWithRole(RoleName::Staff, grant: [Permission::TasksManage]));

        $this->getJson(route('daily-tasks.data'))->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.project', null);
        $this->getJson(route('daily-tasks.show', $id))->assertForbidden();
        $this->send('PATCH', route('daily-tasks.progress', $id), ['status' => 'selesai'])->assertForbidden();
        $this->send('DELETE', route('daily-tasks.destroy', $id))->assertForbidden();
        $this->assign($member, ['project_id' => $this->project->id])->assertStatus(422)->assertJsonValidationErrors('project_id');
    }

    public function test_documentation_is_private_to_assignee_and_managers(): void
    {
        Storage::fake('local');
        $staff = $this->userWithRole(RoleName::Staff);
        $task = $this->task($staff);
        $this->actingAs($staff);
        $this->send('POST', route('daily-tasks.attachments', $task), ['file' => UploadedFile::fake()->image('hasil.jpg')])->assertCreated();
        $file = $this->getJson(route('daily-tasks.show', $task))->assertOk()->json('data.attachments.0');

        $this->assertTrue($file['can_delete']);
        $this->get($file['url'])->assertOk();
        $this->actingAs($this->userWithRole(RoleName::Staff));
        $this->get($file['url'])->assertForbidden();
        $this->send('DELETE', route('attachments.destroy', $file['id']))->assertForbidden();
    }

    public function test_list_filters_open_tasks_and_sorts(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);
        $done = $this->task($staff);
        $this->assign($staff, ['title' => 'Antar', 'task_date' => '2026-01-10'])->assertCreated();
        $this->send('PATCH', route('daily-tasks.progress', $done), ['status' => 'selesai'])->assertOk();
        $titles = fn (array $query) => collect($this->getJson(route('daily-tasks.data', $query))->assertOk()->json('data.items'))->pluck('title')->all();

        $this->assertSame(['Antar'], $titles(['status' => 'terbuka']));
        $this->assertSame(['Antar', 'Potong kain'], $titles(['sort' => 'title']));
        $this->assertSame(['Antar'], $titles(['from' => '2026-01-01', 'to' => '2026-01-31']));
        $this->assertSame([], $titles(['mine' => 1]));
        $this->assertSame([], $titles(['assignee_id' => $this->owner->id]));
    }
}

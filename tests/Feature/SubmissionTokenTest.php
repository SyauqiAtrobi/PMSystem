<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Http\Middleware\PreventDuplicateSubmission;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubmissionTokenTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function projectPayload(User $user): array
    {
        return ['name' => 'Proyek Uji', 'pic_id' => $user->id, 'start_date' => '2026-12-01'];
    }

    public function test_write_without_valid_token_is_rejected_and_stores_nothing(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        $this->actingAs($admin);

        $this->postJson(route('projects.store'), $this->projectPayload($admin))
            ->assertStatus(422)->assertJsonValidationErrors('submission_token');

        foreach (['', 'bukan-uuid'] as $token) {
            $this->withSubmissionToken($token)
                ->postJson(route('projects.store'), $this->projectPayload($admin))
                ->assertStatus(422)->assertJsonValidationErrors('submission_token');
        }

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_delete_without_token_is_rejected(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        $this->actingAs($admin)->withSubmissionToken()
            ->postJson(route('projects.store'), $this->projectPayload($admin))->assertCreated();
        $project = Project::query()->sole();

        $this->flushHeaders();
        $this->deleteJson(route('projects.destroy', $project))->assertStatus(422);
        $this->assertModelExists($project);

        $this->withSubmissionToken()->deleteJson(route('projects.destroy', $project))->assertOk();
        $this->assertModelMissing($project);
    }

    public function test_repeated_submission_with_same_token_is_stored_once(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        $this->actingAs($admin)->withSubmissionToken();

        $this->postJson(route('projects.store'), $this->projectPayload($admin))->assertCreated();
        $this->postJson(route('projects.store'), $this->projectPayload($admin))->assertStatus(409);

        $this->assertDatabaseCount('projects', 1);
    }

    public function test_token_is_released_after_failed_submission(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        $this->actingAs($admin)->withSubmissionToken();

        $this->postJson(route('projects.store'), [])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson(route('projects.store'), $this->projectPayload($admin))->assertCreated();
    }

    public function test_same_token_from_another_user_is_not_a_duplicate(): void
    {
        $token = Str::uuid()->toString();

        foreach ([$this->userWithRole(RoleName::Admin), $this->userWithRole(RoleName::Admin)] as $admin) {
            $this->actingAs($admin)->withSubmissionToken($token)
                ->postJson(route('projects.store'), $this->projectPayload($admin))->assertCreated();
        }

        $this->assertDatabaseCount('projects', 2);
    }

    public function test_login_and_logout_work_without_token(): void
    {
        $user = $this->userWithRole(RoleName::Staff);

        $this->post(route('login.attempt'), ['login' => $user->username, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_every_write_route_is_guarded_except_login_and_logout(): void
    {
        $this->assertSame(['login.attempt', 'logout'], PreventDuplicateSubmission::EXCEPT_ROUTES);
        app(Kernel::class);
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) === []
                || ! str_starts_with($route->getActionName(), 'App\\')) {
                continue;
            }

            $this->assertContains(PreventDuplicateSubmission::class, Route::gatherRouteMiddleware($route), $route->uri());
            $checked++;
        }

        $this->assertGreaterThan(50, $checked);
    }

    public function test_guest_write_gets_401_before_token_check(): void
    {
        $this->postJson(route('projects.store'), [])->assertUnauthorized();
    }
}

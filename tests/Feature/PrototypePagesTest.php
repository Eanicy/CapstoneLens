<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PrototypePagesTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $this->actingAs($student);
    }

    public function test_public_prototype_pages_render_stitch_screen_content(): void
    {
        $this->withoutVite();

        $pages = ['/repository' => 'Manuscript Repository'];

        foreach ($pages as $uri => $expectedText) {
            $this->get($uri)->assertOk()->assertSee($expectedText);
        }
        $this->get('/similarity-result')->assertRedirect(route('assessment-result'));
    }

    public function test_guests_are_redirected_from_student_workspace_pages(): void
    {
        $this->withoutVite();
        auth()->logout();

        $this->get('/')->assertRedirect(route('login'));
        $this->get('/profile')->assertRedirect(route('login'));
        $this->get('/submit-idea')->assertRedirect(route('login'));
        $this->get('/assessment-result')->assertRedirect(route('login'));
    }

    public function test_authenticated_students_can_open_submission_pages(): void
    {
        $this->withoutVite();

        $this->get('/submit-idea')->assertOk()->assertSee('Submit Capstone Idea');
        $this->get('/assessment-result')->assertOk()->assertSee('Assessment Analysis');
    }
}

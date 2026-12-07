<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed_with_breadcrumb(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', escape: false);
    }

    public function test_non_admin_cannot_open_profile_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/profile')
            ->assertForbidden();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->patch('/profile', ['name' => 'Test User', 'email' => 'test@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_profile_update_cannot_escalate_privileges(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => false,
            'is_active' => false,
        ]);

        $this->assertTrue($user->refresh()->isActiveAdmin());
    }

    public function test_account_deletion_from_ui_is_disabled(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->delete('/profile')->assertStatus(405);

        $this->assertNotNull($user->fresh());
    }
}
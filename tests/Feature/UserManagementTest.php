<?php

namespace Tests\Feature;

use App\Models\CategoryAccess;
use App\Models\Flashcard;
use App\Models\FlashcardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_profile_and_password(): void
    {
        $user = User::factory()->create([
            'email' => 'old@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
            'roles' => [],
        ]);

        $this->actingAs($user)
            ->putJson('/api/profile', [
                'name' => 'New Name',
                'email' => 'new@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'new@example.com');

        $this->actingAs($user)
            ->putJson('/api/profile/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_manage_user_role_can_manage_users(): void
    {
        $manager = User::factory()->create([
            'is_active' => true,
            'roles' => ['manageUser'],
        ]);

        $this->actingAs($manager)
            ->postJson('/api/users', [
                'name' => 'Member',
                'email' => 'member@example.com',
                'password' => 'password123',
                'is_active' => true,
                'roles' => [],
            ])
            ->assertCreated()
            ->assertJsonPath('user.email', 'member@example.com');

        $member = User::query()->where('email', 'member@example.com')->firstOrFail();

        $this->actingAs($manager)
            ->putJson("/api/users/{$member->id}", [
                'name' => 'Member',
                'email' => 'member@example.com',
                'is_active' => false,
                'roles' => ['manageUser'],
            ])
            ->assertOk()
            ->assertJsonPath('user.is_active', false)
            ->assertJsonPath('user.roles.0', 'manageUser');

        $this->actingAs($manager)
            ->deleteJson("/api/users/{$member->id}")
            ->assertOk();
    }

    public function test_user_without_manage_user_role_cannot_manage_users(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'roles' => [],
        ]);

        $this->actingAs($user)
            ->getJson('/api/users')
            ->assertForbidden();
    }

    public function test_last_active_user_manager_cannot_remove_their_own_manager_role(): void
    {
        $manager = User::factory()->create([
            'is_active' => true,
            'roles' => ['manageUser'],
        ]);

        $this->actingAs($manager)
            ->putJson("/api/users/{$manager->id}", [
                'name' => $manager->name,
                'email' => $manager->email,
                'is_active' => true,
                'roles' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The last active user manager cannot be deactivated or lose the manage-user role.');

        $this->assertTrue($manager->refresh()->hasRole('manageUser'));
    }

    public function test_manager_can_edit_user_category_accesses(): void
    {
        $manager = User::factory()->create([
            'is_active' => true,
            'roles' => ['manageUser'],
        ]);
        $member = User::factory()->create([
            'is_active' => true,
            'roles' => [],
        ]);
        $category = FlashcardCategory::query()->create(['name' => 'Assigned']);
        $removedCategory = FlashcardCategory::query()->create(['name' => 'Removed']);

        CategoryAccess::query()->create([
            'user_id' => $member->id,
            'flashcard_category_id' => $category->id,
            'can_edit' => true,
            'steps' => [2, 4],
        ]);
        $removedAccess = CategoryAccess::query()->create([
            'user_id' => $member->id,
            'flashcard_category_id' => $removedCategory->id,
            'can_edit' => true,
            'steps' => [3, 6],
        ]);
        $flashcard = Flashcard::query()->create([
            'flashcard_category_id' => $removedCategory->id,
            'title' => 'Removed study card',
        ]);
        $removedStudyCard = $removedAccess->studyCards()->create([
            'flashcard_id' => $flashcard->id,
            'step_index' => 0,
            'entered_at' => now(),
            'due_at' => now(),
        ]);

        $this->actingAs($manager)
            ->getJson("/api/users/{$member->id}")
            ->assertOk()
            ->assertJsonPath('user.id', $member->id)
            ->assertJsonCount(2, 'categories');

        $this->actingAs($manager)
            ->putJson("/api/users/{$member->id}/category-accesses", [
                'accesses' => [
                    ['category_id' => $category->id, 'has_access' => true, 'can_edit' => false],
                    ['category_id' => $removedCategory->id, 'has_access' => false, 'can_edit' => false],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('category_accesses', [
            'user_id' => $member->id,
            'flashcard_category_id' => $category->id,
            'can_edit' => false,
        ]);
        $this->assertDatabaseMissing('category_accesses', [
            'user_id' => $member->id,
            'flashcard_category_id' => $removedCategory->id,
        ]);
        $this->assertDatabaseMissing('study_cards', [
            'id' => $removedStudyCard->id,
        ]);
    }

    public function test_saving_one_category_preserves_unmentioned_edit_access_and_study_progress(): void
    {
        $manager = User::factory()->create(['roles' => ['manageUser']]);
        $member = User::factory()->create(['roles' => ['accessAllCategories']]);
        $edited = FlashcardCategory::query()->create(['name' => 'Edited']);
        $imported = FlashcardCategory::query()->create(['name' => 'Added while form was open']);
        $access = $imported->accesses()->create([
            'user_id' => $member->id, 'can_edit' => true, 'steps' => [3, 9],
        ]);
        $card = $imported->flashcards()->create(['title' => 'Keep progress']);
        $studyCard = $access->studyCards()->create([
            'flashcard_id' => $card->id, 'step_index' => 1, 'entered_at' => now(), 'due_at' => now()->addDays(3),
        ]);

        $this->actingAs($manager)->putJson("/api/users/{$member->id}/category-accesses", [
            'accesses' => [['category_id' => $edited->id, 'has_access' => true, 'can_edit' => false]],
        ])->assertOk();

        $this->assertDatabaseHas('category_accesses', ['id' => $access->id, 'can_edit' => true]);
        $this->assertSame([3, 9], $access->fresh()->steps);
        $this->assertDatabaseHas('study_cards', ['id' => $studyCard->id, 'step_index' => 1]);
        $this->actingAs($member)->getJson("/api/categories/{$imported->id}")
            ->assertOk()->assertJsonPath('access.can_edit', true);
    }

    public function test_unchanged_stale_form_rows_do_not_downgrade_new_edit_access(): void
    {
        $manager = User::factory()->create(['roles' => ['manageUser']]);
        $category = FlashcardCategory::query()->create(['name' => 'Imported']);
        $access = $category->accesses()->create([
            'user_id' => $manager->id, 'can_edit' => true, 'steps' => [2, 5],
        ]);

        $this->actingAs($manager)->putJson("/api/users/{$manager->id}/category-accesses", [
            'accesses' => [[
                'category_id' => $category->id, 'has_access' => true, 'can_edit' => false,
                'previous' => ['has_access' => true, 'can_edit' => false],
            ]],
        ])->assertOk();
        $this->assertTrue($access->fresh()->can_edit);
    }

    public function test_conflicting_stale_permission_edits_are_rejected_before_any_changes(): void
    {
        $manager = User::factory()->create(['roles' => ['manageUser']]);
        $first = FlashcardCategory::query()->create(['name' => 'First']);
        $second = FlashcardCategory::query()->create(['name' => 'Second']);
        $access = $second->accesses()->create([
            'user_id' => $manager->id, 'can_edit' => true, 'steps' => [2, 5],
        ]);
        $this->actingAs($manager)->putJson("/api/users/{$manager->id}/category-accesses", [
            'accesses' => [
                ['category_id' => $first->id, 'has_access' => true, 'can_edit' => true, 'previous' => ['has_access' => false, 'can_edit' => false]],
                ['category_id' => $second->id, 'has_access' => false, 'can_edit' => false, 'previous' => ['has_access' => true, 'can_edit' => false]],
            ],
        ])->assertStatus(409);
        $this->assertTrue($access->fresh()->can_edit);
        $this->assertDatabaseMissing('category_accesses', ['user_id' => $manager->id, 'flashcard_category_id' => $first->id]);
    }

    public function test_saving_no_permission_changes_leaves_all_accesses_untouched(): void
    {
        $manager = User::factory()->create(['roles' => ['manageUser']]);
        $category = FlashcardCategory::query()->create(['name' => 'Keep']);
        $access = $category->accesses()->create(['user_id' => $manager->id, 'can_edit' => true, 'steps' => [3, 6]]);
        $this->actingAs($manager)->putJson("/api/users/{$manager->id}/category-accesses", ['accesses' => []])->assertOk();
        $this->assertTrue($access->fresh()->can_edit);
    }
}

<?php

namespace Tests\Feature;

use App\Models\CategoryAccess;
use App\Models\FlashcardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CardEditingTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_a_study_card_removes_discarded_media_and_preserves_study_progress(): void
    {
        $disk = Storage::fake('public');
        $legacy = Storage::fake('legacy-test');
        $this->app->usePublicPath($legacy->path(''));
        [$user, $category, $access, $card] = $this->card();
        $image = 'flashcards/images/front.png';
        $audio = 'flashcards/ai/audios/selected-word.mp3';
        $legacyAudio = 'uploads/flashcards/audios/old.mp3';
        $keptImage = 'flashcards/ai/images/back.png';
        foreach ([$image, $audio, $keptImage] as $file) {
            $disk->put($file, 'media');
        }
        $legacy->put($legacyAudio, 'audio');
        $card->sides()->create([
            'side_number' => 1, 'content' => 'Front', 'images' => [$image],
            'audios' => [$audio, '/'.$legacyAudio], 'audio_descriptions' => ['Selected word', null],
        ]);
        $card->sides()->create(['side_number' => 2, 'content' => 'Back', 'images' => [$keptImage]]);
        $studyCard = $access->studyCards()->create([
            'flashcard_id' => $card->id, 'step_index' => 2, 'due_at' => now()->addDays(4),
        ]);
        $progress = $studyCard->refresh()->getAttributes();
        $this->actingAs($user)->getJson("/api/categories/{$category->id}/study-cards?step=2")
            ->assertOk()->assertJsonPath('access.can_edit', true);

        $this->actingAs($user)->post("/api/categories/{$category->id}/flashcards/{$card->id}", [
            '_method' => 'PUT',
            'title' => 'Edited while studying',
            'type' => 'english-passive',
            'sides' => [[
                'side_number' => 2, 'content' => 'Edited back', 'images' => [$keptImage],
            ]],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('media_deleted', true)
            ->assertJsonCount(1, 'flashcard.sides')
            ->assertJsonPath('flashcard.sides.0.side_number', 2);

        $disk->assertMissing([$image, $audio]);
        $legacy->assertMissing($legacyAudio);
        $disk->assertExists($keptImage);
        $this->assertSame($progress, $studyCard->refresh()->getAttributes());
        $this->actingAs($user)->getJson("/api/categories/{$category->id}/study-cards?step=2")
            ->assertOk()
            ->assertJsonPath('cards.0.flashcard.title', 'Edited while studying')
            ->assertJsonPath('cards.0.flashcard.sides.0.content', 'Edited back');
    }

    public function test_removing_media_preserves_shared_files_until_the_last_card_is_removed(): void
    {
        $disk = Storage::fake('public');
        [$user, $category, $access, $card] = $this->card();
        $image = 'flashcards/images/shared.png';
        $audio = 'flashcards/audios/shared.mp3';
        $disk->put($image, 'image');
        $disk->put($audio, 'audio');
        $card->sides()->create(['side_number' => 1, 'content' => 'Shared', 'images' => [$image], 'audios' => [$audio]]);
        $otherCard = $category->flashcards()->create(['title' => 'Other card']);
        $otherCard->sides()->create([
            'side_number' => 1, 'content' => 'Still uses media',
            'images' => ["/storage/{$image}"], 'audios' => [url("/storage/{$audio}")],
        ]);
        $this->actingAs($user)->putJson("/api/categories/{$category->id}/flashcards/{$card->id}", [
            'sides' => [['side_number' => 1, 'content' => 'No media']],
        ])->assertOk()->assertJsonPath('media_deleted', true);
        $disk->assertExists([$image, $audio]);

        $this->actingAs($user)->deleteJson("/api/categories/{$category->id}/flashcards/{$otherCard->id}")
            ->assertOk()->assertJsonPath('media_deleted', true);
        $disk->assertMissing([$image, $audio]);
    }

    public function test_invalid_or_unauthorized_edits_preserve_files_and_existing_content(): void
    {
        $disk = Storage::fake('public');
        [$user, $category, $access, $card] = $this->card();
        $image = 'flashcards/images/keep.png';
        $disk->put($image, 'image');
        $card->sides()->create(['side_number' => 1, 'content' => 'Original', 'images' => [$image]]);
        $url = "/api/categories/{$category->id}/flashcards/{$card->id}";
        $this->actingAs($user)->putJson($url, [
            'sides' => [['side_number' => 1, 'content' => '']],
        ])->assertUnprocessable();
        $access->update(['can_edit' => false]);
        $this->actingAs($user)->putJson($url, [
            'sides' => [['side_number' => 1, 'content' => 'Unauthorized']],
        ])->assertForbidden();
        $disk->assertExists($image);
        $this->assertSame('Original', $card->sides()->firstOrFail()->content);
    }

    public function test_failed_storage_cleanup_is_reported_without_claiming_all_files_were_deleted(): void
    {
        $disk = Storage::fake('public');
        [$user, $category, $access, $card] = $this->card();
        $image = 'flashcards/images/cannot-delete.png';
        $disk->put($image, 'image');
        $card->sides()->create(['side_number' => 1, 'content' => 'Original', 'images' => [$image]]);
        $failingDisk = \Mockery::mock($disk)->makePartial();
        $failingDisk->shouldReceive('delete')->with([$image])->once()->andReturnFalse();
        Storage::set('public', $failingDisk);
        $this->actingAs($user)->putJson("/api/categories/{$category->id}/flashcards/{$card->id}", [
            'sides' => [['side_number' => 1, 'content' => 'Edited']],
        ])->assertOk()->assertJsonPath('media_deleted', false);
        $disk->assertExists($image);
    }

    public function test_edit_access_is_enforced_for_the_exact_category_and_card(): void
    {
        [$user, $category, $access, $card] = $this->card();
        $card->sides()->create(['side_number' => 1, 'content' => 'Original']);
        $otherCategory = FlashcardCategory::query()->create(['name' => 'Other editable deck']);
        $otherCategory->accesses()->create([
            'user_id' => $user->id, 'can_edit' => true, 'steps' => CategoryAccess::DEFAULT_STEPS,
        ]);
        $payload = ['sides' => [['side_number' => 1, 'content' => 'Changed']]];
        $this->actingAs($user)->putJson("/api/categories/{$otherCategory->id}/flashcards/{$card->id}", $payload)
            ->assertNotFound();

        $reader = User::factory()->create(['roles' => ['accessAllCategories']]);
        $this->actingAs($reader)->putJson("/api/categories/{$category->id}/flashcards/{$card->id}", $payload)
            ->assertNotFound();
        $category->accesses()->create([
            'user_id' => $reader->id, 'can_edit' => false, 'steps' => CategoryAccess::DEFAULT_STEPS,
        ])->studyCards()->create(['flashcard_id' => $card->id]);
        $this->actingAs($reader)->getJson("/api/categories/{$category->id}/study?step=0")
            ->assertOk()->assertJsonPath('access.can_edit', false);
        $this->actingAs($reader)->putJson("/api/categories/{$category->id}/flashcards/{$card->id}", $payload)
            ->assertForbidden();
        $this->assertSame('Original', $card->sides()->firstOrFail()->content);
    }

    private function card(): array
    {
        $user = User::factory()->create();
        $category = FlashcardCategory::query()->create(['name' => 'Editable study deck']);
        $access = $category->accesses()->create([
            'user_id' => $user->id, 'can_edit' => true, 'steps' => CategoryAccess::DEFAULT_STEPS,
        ]);
        $card = $category->flashcards()->create(['title' => 'Original title']);

        return [$user, $category, $access, $card];
    }
}

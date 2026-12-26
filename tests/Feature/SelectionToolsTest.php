<?php

namespace Tests\Feature;

use App\Models\CategoryAccess;
use App\Models\FlashcardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SelectionToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_pronunciation_uses_existing_speech_service_and_preserves_legacy_audio(): void
    {
        Storage::fake('public');
        config(['services.openai.key' => 'test-key']);
        Http::fake(['*/audio/speech' => Http::response('pronunciation', 200)]);
        [$user, $category, $card, $side] = $this->card();
        $side->update(['audios' => ['flashcards/audios/old.mp3']]);

        $this->assertNull($side->audio_descriptions);
        $this->actingAs($user)->getJson("/api/categories/{$category->id}/flashcards")
            ->assertOk()->assertJsonPath('flashcards.0.sides.0.audio_descriptions.0', null);

        $response = $this->actingAs($user)->postJson($this->pronunciationUrl($category, $card, $side), ['text' => 'hello world'])
            ->assertCreated()
            ->assertJsonCount(2, 'side.audios')
            ->assertJsonPath('side.audio_descriptions.0', null)
            ->assertJsonPath('side.audio_descriptions.1', 'hello world');

        $side->refresh();
        $this->assertSame('Say hello world.', $side->content);
        $this->assertSame('flashcards/audios/old.mp3', $side->audios[0]);
        Storage::disk('public')->assertExists($side->audios[1]);
        $this->assertSame(Storage::disk('public')->url($side->audios[1]), $response->json('side.audios.1'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/audio/speech')
            && $request['input'] === 'hello world'
            && $request['model'] === config('services.openai.tts_model')
            && $request['voice'] === config('services.openai.tts_voice'));

        $category->accesses()->first()->studyCards()->create(['flashcard_id' => $card->id]);
        $this->actingAs($user)->getJson("/api/categories/{$category->id}/study?step=0")
            ->assertOk()
            ->assertJsonPath('access.can_edit', true)
            ->assertJsonPath('cards.0.flashcard.sides.0.audio_descriptions.1', 'hello world');
    }

    public function test_pronunciation_rejects_read_only_access_wrong_sides_and_unselected_text(): void
    {
        config(['services.openai.key' => 'test-key']);
        Http::fake();
        [$user, $category, $card, $side] = $this->card();
        $url = $this->pronunciationUrl($category, $card, $side);
        $category->accesses()->first()->update(['can_edit' => false]);
        $this->actingAs($user)->postJson($url, ['text' => 'hello'])->assertForbidden();
        $category->accesses()->first()->update(['can_edit' => true]);
        $otherCard = $category->flashcards()->create(['title' => 'Other']);
        $this->actingAs($user)->postJson($this->pronunciationUrl($category, $otherCard, $side), ['text' => 'hello'])->assertNotFound();
        $this->actingAs($user)->postJson($url, ['text' => 'absent phrase'])->assertUnprocessable();
        $this->actingAs($user)->postJson($url, ['text' => str_repeat('x', 1001)])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_generated_audio_is_cleaned_up_if_the_side_was_deleted_during_generation(): void
    {
        Storage::fake('public');
        config(['services.openai.key' => 'test-key']);
        [$user, $category, $card, $side] = $this->card();
        Http::fake(function () use ($side) {
            $side->delete();

            return Http::response('pronunciation', 200);
        });
        $this->actingAs($user)->postJson($this->pronunciationUrl($category, $card, $side), ['text' => 'hello'])
            ->assertNotFound();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_pronunciation_appends_to_the_latest_audio_list_and_handles_generation_failure(): void
    {
        Storage::fake('public');
        config(['services.openai.key' => 'test-key']);
        [$user, $category, $card, $side] = $this->card();
        $fail = false;
        Http::fake(function () use ($side, &$fail) {
            if ($fail) {
                return Http::response([], 503);
            }

            $side->update(['audios' => ['flashcards/audios/concurrent.mp3'], 'audio_descriptions' => ['Earlier pronunciation']]);

            return Http::response('pronunciation', 200);
        });
        $url = $this->pronunciationUrl($category, $card, $side);
        $this->actingAs($user)->postJson($url, ['text' => 'hello'])
            ->assertCreated()
            ->assertJsonPath('side.audio_descriptions', ['Earlier pronunciation', 'hello']);
        $audios = $side->refresh()->audios;
        $fail = true;
        $this->actingAs($user)->postJson($url, ['text' => 'world'])->assertUnprocessable();
        $this->assertSame($audios, $side->refresh()->audios);
    }

    public function test_audio_descriptions_are_saved_with_links_and_uploads_and_retained_by_older_clients(): void
    {
        Storage::fake('public');
        [$user, $category] = $this->card();
        $response = $this->actingAs($user)->post("/api/categories/{$category->id}/flashcards", [
            'title' => 'Described audio',
            'sides' => [[
                'side_number' => 1,
                'content' => 'Hello',
                'audios' => ['/storage/flashcards/audios/hello.mp3'],
                'audio_descriptions' => ['Hello pronunciation'],
                'audio_files' => [UploadedFile::fake()->create('world.mp3', 1, 'audio/mpeg')],
                'audio_file_descriptions' => ['World pronunciation'],
            ]],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('flashcard.sides.0.audio_descriptions', ['Hello pronunciation', 'World pronunciation']);

        $cardId = $response->json('flashcard.id');
        $this->actingAs($user)->putJson("/api/categories/{$category->id}/flashcards/{$cardId}", [
            'sides' => [[
                'side_number' => 1,
                'content' => 'Updated',
                'audios' => $response->json('flashcard.sides.0.audios'),
            ]],
        ])->assertOk()->assertJsonPath('flashcard.sides.0.audio_descriptions', ['Hello pronunciation', 'World pronunciation']);
    }

    private function card(): array
    {
        $user = User::factory()->create();
        $category = FlashcardCategory::query()->create(['name' => 'Selection tools']);
        $category->accesses()->create(['user_id' => $user->id, 'can_edit' => true, 'steps' => CategoryAccess::DEFAULT_STEPS]);
        $card = $category->flashcards()->create(['title' => 'Greeting']);
        $side = $card->sides()->create(['side_number' => 1, 'content' => 'Say hello world.']);

        return [$user, $category, $card, $side];
    }

    private function pronunciationUrl($category, $card, $side): string
    {
        return "/api/categories/{$category->id}/flashcards/{$card->id}/sides/{$side->id}/pronunciation";
    }
}

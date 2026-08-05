<?php

use Illuminate\Support\Facades\Queue;
use Outhebox\Translations\Enums\TranslationStatus;
use Outhebox\Translations\Jobs\AutoTranslateLanguageJob;
use Outhebox\Translations\Models\Contributor;
use Outhebox\Translations\Models\Language;
use Outhebox\Translations\Models\Translation;
use Outhebox\Translations\Models\TranslationKey;
use Outhebox\Translations\Services\AutoTranslator;

beforeEach(function () {
    useContributorAuth();
    $this->contributor = Contributor::factory()->owner()->create();
});

it('dispatches the auto translate job when adding a language', function () {
    Queue::fake();
    config(['translations.google_translate' => true]);

    $source = Language::factory()->create(['code' => 'en', 'is_source' => true, 'active' => true]);
    $language = Language::factory()->create(['code' => 'fr', 'active' => false]);

    $this->actingAs($this->contributor, 'translations')
        ->post(route('ltu.languages.store'), [
            'language_ids' => [$language->id],
            'auto_translate' => true,
        ])
        ->assertRedirect(route('ltu.languages.index'));

    Queue::assertPushed(AutoTranslateLanguageJob::class, fn ($job) => $job->language->is($language));
});

it('does not dispatch the auto translate job when disabled by config', function () {
    Queue::fake();
    config(['translations.google_translate' => false]);

    $source = Language::factory()->create(['code' => 'en', 'is_source' => true, 'active' => true]);
    $language = Language::factory()->create(['code' => 'fr', 'active' => false]);

    $this->actingAs($this->contributor, 'translations')
        ->post(route('ltu.languages.store'), [
            'language_ids' => [$language->id],
            'auto_translate' => true,
        ])
        ->assertRedirect(route('ltu.languages.index'));

    Queue::assertNotPushed(AutoTranslateLanguageJob::class);
});

it('does not dispatch the auto translate job when not requested', function () {
    Queue::fake();
    config(['translations.google_translate' => true]);

    $source = Language::factory()->create(['code' => 'en', 'is_source' => true, 'active' => true]);
    $language = Language::factory()->create(['code' => 'fr', 'active' => false]);

    $this->actingAs($this->contributor, 'translations')
        ->post(route('ltu.languages.store'), [
            'language_ids' => [$language->id],
        ])
        ->assertRedirect(route('ltu.languages.index'));

    Queue::assertNotPushed(AutoTranslateLanguageJob::class);
});

it('dispatches the auto translate job when creating a custom language', function () {
    Queue::fake();
    config(['translations.google_translate' => true]);

    Language::factory()->create(['code' => 'en', 'is_source' => true, 'active' => true]);

    $this->actingAs($this->contributor, 'translations')
        ->post(route('ltu.languages.store-custom'), [
            'code' => 'de',
            'name' => 'German',
            'native_name' => 'Deutsch',
            'rtl' => false,
            'auto_translate' => true,
        ])
        ->assertRedirect(route('ltu.languages.index'));

    Queue::assertPushed(AutoTranslateLanguageJob::class);
});

it('auto translates untranslated keys for the language', function () {
    config(['translations.google_translate' => true]);

    $source = Language::factory()->create(['code' => 'en', 'is_source' => true, 'active' => true]);
    $language = Language::factory()->create(['code' => 'fr', 'active' => true]);

    $key = TranslationKey::factory()->create();
    Translation::factory()->create([
        'translation_key_id' => $key->id,
        'language_id' => $source->id,
        'value' => 'Hello',
        'status' => 'translated',
    ]);
    $translation = Translation::factory()->create([
        'translation_key_id' => $key->id,
        'language_id' => $language->id,
        'value' => null,
        'status' => 'untranslated',
    ]);

    $translator = new class extends AutoTranslator
    {
        public function translate(string $from, string $to, string $text): string
        {
            return "[$to] $text";
        }
    };

    $job = new AutoTranslateLanguageJob($language);
    $job->handle($translator);

    expect($translation->refresh()->value)->toBe('[fr] Hello');
    expect($translation->refresh()->status)->toBe(TranslationStatus::Translated);
});

it('keeps untranslated keys without a source value', function () {
    config(['translations.google_translate' => true]);

    $source = Language::factory()->create(['code' => 'en', 'is_source' => true, 'active' => true]);
    $language = Language::factory()->create(['code' => 'fr', 'active' => true]);

    $key = TranslationKey::factory()->create();
    Translation::factory()->create([
        'translation_key_id' => $key->id,
        'language_id' => $source->id,
        'value' => null,
        'status' => 'untranslated',
    ]);
    $translation = Translation::factory()->create([
        'translation_key_id' => $key->id,
        'language_id' => $language->id,
        'value' => null,
        'status' => 'untranslated',
    ]);

    $job = new AutoTranslateLanguageJob($language);
    $job->handle(app(AutoTranslator::class));

    expect($translation->refresh()->value)->toBeNull();
    expect($translation->refresh()->status)->toBe(TranslationStatus::Untranslated);
});

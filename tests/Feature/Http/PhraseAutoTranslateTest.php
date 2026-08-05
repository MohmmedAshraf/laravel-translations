<?php

use Outhebox\Translations\Models\Contributor;
use Outhebox\Translations\Models\Language;
use Outhebox\Translations\Models\Translation;
use Outhebox\Translations\Models\TranslationKey;
use Outhebox\Translations\Services\AutoTranslator;

beforeEach(function () {
    useContributorAuth();
    $this->contributor = Contributor::factory()->owner()->create();
});

it('returns a translated value for a phrase', function () {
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

    $this->app->instance(AutoTranslator::class, new class extends AutoTranslator
    {
        public function translate(string $from, string $to, string $text): string
        {
            return "[$to] $text";
        }
    });

    $this->actingAs($this->contributor, 'translations')
        ->post(route('ltu.phrases.auto-translate', ['language' => $language, 'translationKey' => $key]))
        ->assertOk()
        ->assertJson(['value' => '[fr] Hello']);
});

it('returns an error when there is no source text', function () {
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

    $this->actingAs($this->contributor, 'translations')
        ->post(route('ltu.phrases.auto-translate', ['language' => $language, 'translationKey' => $key]))
        ->assertOk()
        ->assertJson(['value' => '']);
});

it('rejects auto translate when google translate is disabled', function () {
    config(['translations.google_translate' => false]);

    $source = Language::factory()->create(['code' => 'en', 'is_source' => true, 'active' => true]);
    $language = Language::factory()->create(['code' => 'fr', 'active' => true]);

    $key = TranslationKey::factory()->create();
    Translation::factory()->create([
        'translation_key_id' => $key->id,
        'language_id' => $source->id,
        'value' => 'Hello',
        'status' => 'translated',
    ]);

    $this->actingAs($this->contributor, 'translations')
        ->post(route('ltu.phrases.auto-translate', ['language' => $language, 'translationKey' => $key]))
        ->assertForbidden();
});

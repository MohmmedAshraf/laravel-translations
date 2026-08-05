<?php

use Outhebox\Translations\Models\Language;
use Outhebox\Translations\Services\AutoTranslator;

it('returns empty string when the source text is empty', function () {
    $translator = new AutoTranslator;

    expect($translator->translate('en', 'fr', ''))->toBe('');
});

it('returns the text unchanged when source and target match', function () {
    $translator = new AutoTranslator;

    expect($translator->translate('en', 'en', 'Hello :name'))->toBe('Hello :name');
});

it('does not translate the source language', function () {
    $source = Language::factory()->create(['is_source' => true, 'active' => true]);
    $translator = new AutoTranslator;

    expect($translator->translateForLanguage($source))->toBe(0);
});

it('does nothing when there is no source language', function () {
    $language = Language::factory()->create(['active' => true]);

    expect((new AutoTranslator)->translateForLanguage($language))->toBe(0);
});

<?php

namespace Outhebox\Translations\Services;

use Outhebox\Translations\Enums\TranslationStatus;
use Outhebox\Translations\Models\Language;
use Outhebox\Translations\Models\Translation;
use Stichoza\GoogleTranslate\GoogleTranslate;
use Throwable;

class AutoTranslator
{
    public function translate(string $from, string $to, string $text): string
    {
        if ($text === '') {
            return '';
        }

        if ($from === $to) {
            return $text;
        }

        try {
            return (new GoogleTranslate($to, $from))->preserveParameters()->translate($text) ?? '';
        } catch (Throwable) {
            return '';
        }
    }

    public function translateForLanguage(Language $language): int
    {
        if ($language->isSource()) {
            return 0;
        }

        $source = Language::source();

        if (! $source) {
            return 0;
        }

        $count = 0;

        Translation::query()
            ->where('language_id', $language->id)
            ->where('status', TranslationStatus::Untranslated->value)
            ->chunkById(200, function ($translations) use ($language, $source, &$count): void {
                $sourceValues = Translation::query()
                    ->whereIn('translation_key_id', $translations->pluck('translation_key_id')->all())
                    ->where('language_id', $source->id)
                    ->pluck('value', 'translation_key_id');

                foreach ($translations as $translation) {
                    $sourceValue = $sourceValues[$translation->translation_key_id] ?? null;

                    if (! $sourceValue) {
                        continue;
                    }

                    $value = $this->translate($source->code, $language->code, $sourceValue);

                    if ($value === '') {
                        continue;
                    }

                    $translation->update([
                        'value' => $value,
                        'status' => TranslationStatus::Translated->value,
                    ]);

                    $count++;
                }
            });

        return $count;
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class CategoryTranslationTest extends TestCase
{
    public function test_category_title_and_name_field_are_translated_in_supported_locales(): void
    {
        $keys = [
            'category.title',
            'category.field.name',
        ];

        foreach (['en', 'pt_BR'] as $locale) {
            $translationPath = lang_path("{$locale}/category.json");
            $translations = json_decode(
                file_get_contents($translationPath),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            foreach ($keys as $key) {
                $this->assertArrayHasKey(
                    $key,
                    $translations,
                    "Missing [{$key}] translation in [{$translationPath}]."
                );
                $this->assertNotSame('', trim($translations[$key]));
                $this->assertNotSame($key, $translations[$key]);
            }
        }
    }
}

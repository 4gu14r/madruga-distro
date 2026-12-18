<?php

namespace Tests\Feature;

use Tests\TestCase;

class TransitionItemTranslationTest extends TestCase
{
    public function test_transition_item_audit_fields_are_translated_in_supported_locales(): void
    {
        $keys = [
            'transitionitem.field.parent.item.id',
            'transitionitem.field.direction',
            'transitionitem.field.affects.stock',
            'transitionitem.state.yes',
            'transition.item.direction.in',
            'transition.item.direction.out',
        ];

        foreach (['en', 'pt_BR'] as $locale) {
            $translationPath = lang_path("{$locale}/transition_item.json");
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

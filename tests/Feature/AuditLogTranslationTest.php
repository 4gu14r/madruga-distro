<?php

namespace Tests\Feature;

use Tests\TestCase;

class AuditLogTranslationTest extends TestCase
{
    public function test_authentication_and_crud_audit_events_are_translated_in_supported_locales(): void
    {
        $keys = [
            'audit.enums.created',
            'audit.enums.updated',
            'audit.enums.deleted',
            'audit.enums.auth',
            'user.login.success',
            'user.login.failed',
            'user.login.failed.email',
            'user.logout',
            'log.created.message',
            'log.created.message.detail',
            'log.updated.message',
            'log.updated.message.detail',
            'log.deleted.message',
            'log.deleted.message.detail',
        ];

        foreach (['en', 'pt_BR'] as $locale) {
            $translationPath = lang_path("{$locale}/log.json");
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
                $this->assertNotSame(
                    $key,
                    $translations[$key],
                    "The [{$key}] translation must be human-readable for locale [{$locale}]."
                );
            }
        }
    }
}

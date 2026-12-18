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
            app()->setLocale($locale);

            foreach ($keys as $key) {
                $this->assertNotSame(
                    $key,
                    __($key),
                    "Missing [{$key}] translation for locale [{$locale}]."
                );
            }
        }
    }
}

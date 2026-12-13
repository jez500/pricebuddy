<?php

namespace Tests\Unit\Services\Helpers;

use App\Services\Helpers\SecretSettingsHelper;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Once;
use Tests\TestCase;

class SecretSettingsHelperTest extends TestCase
{
    public function test_plain_value_is_encrypted(): void
    {
        $result = SecretSettingsHelper::prepareForSave('plain', null);

        $this->assertNotSame('plain', $result);
        $this->assertSame('plain', Crypt::decryptString($result));
    }

    public function test_encrypted_value_is_kept(): void
    {
        $encrypted = Crypt::encryptString('secret');

        $this->assertSame($encrypted, SecretSettingsHelper::prepareForSave($encrypted, 'old'));
    }

    public function test_blank_value_keeps_stored(): void
    {
        $this->assertSame('stored', SecretSettingsHelper::prepareForSave('', 'stored'));
        $this->assertSame('stored', SecretSettingsHelper::prepareForSave(null, 'stored'));
        $this->assertNull(SecretSettingsHelper::prepareForSave('', null));
    }

    public function test_decrypt_returns_null_for_garbage(): void
    {
        $this->assertNull(SecretSettingsHelper::decrypt('garbage'));
        $this->assertNull(SecretSettingsHelper::decrypt(''));
        $this->assertNull(SecretSettingsHelper::decrypt(null));
    }

    public function test_the_decrypt_warning_is_logged_once_for_each_value(): void
    {
        Once::flush();
        $warnings = 0;
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$warnings): void {
            if ($event->level === 'warning' && str_contains($event->message, 'could not be decrypted')) {
                $warnings++;
            }
        });

        SecretSettingsHelper::decrypt('garbage-one');
        SecretSettingsHelper::decrypt('garbage-one');
        SecretSettingsHelper::decrypt('garbage-one');
        SecretSettingsHelper::decrypt('garbage-two');

        $this->assertSame(2, $warnings);
    }
}

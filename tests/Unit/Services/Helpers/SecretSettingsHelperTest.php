<?php

namespace Tests\Unit\Services\Helpers;

use App\Services\Helpers\SecretSettingsHelper;
use Illuminate\Support\Facades\Crypt;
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
}

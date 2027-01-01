<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * An encrypted password that reads as '' once it can no longer be decrypted.
 *
 * The app key lives in the phone's Keystore and can get lost, for example
 * when app data is restored onto another device. Throwing would crash the
 * dashboard, and with it the only way to enter the password again.
 *
 * @implements CastsAttributes<string, string>
 */
class StoredPassword implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): string
    {
        try {
            return $value === null ? '' : Crypt::decryptString($value);
        } catch (DecryptException) {
            return '';
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return Crypt::encryptString((string) $value);
    }
}

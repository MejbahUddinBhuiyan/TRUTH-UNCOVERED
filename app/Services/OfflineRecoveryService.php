<?php

namespace App\Services;

use App\Exceptions\OfflineWorkspaceConflict;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Throwable;

/** Authentication reopens only versioned, durably account-bound local keys. */
class OfflineRecoveryService
{
    public function publicKey(): array
    {
        $details = openssl_pkey_get_details($this->privateKey());
        if (! is_array($details) || ! is_string($details['key'] ?? null)) {
            $this->unavailable();
        }

        return [
            'public_key' => $details['key'], 'key_id' => hash('sha256', $details['key']),
            'issued_at' => now()->toIso8601String(),
            'expires_at' => now()->addSeconds((int) config('offline.public_key_ttl_seconds', 86400))->toIso8601String(),
            'envelope_version' => 2,
        ];
    }

    /** A durable permission to encrypt new local work; it grants no authenticated access. */
    public function enroll(User $user): array
    {
        if ($user->isAdmin()) {
            throw new AuthorizationException(__('offline.errors.CITIZEN_REQUIRED'));
        }
        $identity = $user->offlineAccountId();
        $public = $this->publicKey();
        $issued = now()->getTimestamp();
        $expires = $issued + (int) config('offline.enrollment_ttl_seconds', 7776000);
        $proof = Crypt::encryptString(json_encode([
            'version' => 1, 'purpose' => 'offline-write-only', 'account_id' => $identity,
            'key_id' => $public['key_id'], 'issued_at' => $issued, 'expires_at' => $expires,
        ], JSON_THROW_ON_ERROR));

        return [
            ...$public, 'account_id' => $identity, 'enrollment_proof' => $proof,
            'issued_at' => date(DATE_ATOM, $issued), 'expires_at' => date(DATE_ATOM, $expires),
            'envelope_version' => 3,
        ];
    }

    public function recover(User $user, array $input): array
    {
        if ($user->isAdmin()) {
            throw new AuthorizationException(__('offline.errors.CITIZEN_REQUIRED'));
        }
        $identity = $user->offlineAccountId();
        if (! is_string($input['account_id'] ?? null) || ! hash_equals($identity, $input['account_id'])) {
            throw new OfflineWorkspaceConflict('ACCOUNT_CHANGED');
        }
        $key = $this->privateKey();
        $details = openssl_pkey_get_details($key);
        if (! is_string($input['key_id'] ?? null) || ! hash_equals(hash('sha256', $details['key']), $input['key_id'])) {
            $this->invalidEnvelope();
        }
        $wrapped = base64_decode($input['wrapped_key'], true);
        $plaintext = '';
        // OpenSSL OAEP uses SHA-1, matching the WebCrypto wrapping format.
        if (! is_string($wrapped) || strlen($wrapped) !== 512
            || ! openssl_private_decrypt($wrapped, $plaintext, $key, OPENSSL_PKCS1_OAEP_PADDING)) {
            $this->invalidEnvelope();
        }
        try {
            $data = json_decode($plaintext, true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->invalidEnvelope();
        } finally {
            $plaintext = '';
        }
        // Email-only v1 and unbound provisional envelopes are intentionally unrecoverable.
        // Their ciphertext is retained; first claimant authentication cannot establish history.
        $version = is_array($data) ? ($data['version'] ?? null) : null;
        if (! is_array($data) || ! in_array($version, [2, 3], true) || count($data) !== ($version === 3 ? 5 : 4)
            || ! is_string($data['workspace_id'] ?? null) || ! is_string($data['account_id'] ?? null)
            || ! is_string($data['secret'] ?? null)
            || strtolower($data['workspace_id']) !== strtolower($input['workspace_id'])) {
            $this->invalidEnvelope();
        }
        if (! hash_equals($identity, $data['account_id'])) {
            throw new OfflineWorkspaceConflict('ACCOUNT_CHANGED');
        }
        if ($version === 3) {
            $this->validateEnrollment($input, $data, $identity);
        }
        $secret = base64_decode($data['secret'], true);
        if (! is_string($secret) || strlen($secret) !== 32) {
            $this->invalidEnvelope();
        }

        return ['owner' => (string) $user->id, 'account_id' => $identity, 'email' => $user->email, 'secret' => base64_encode($secret)];
    }

    private function validateEnrollment(array $input, array $envelope, string $identity): void
    {
        $proof = $input['enrollment_proof'] ?? null;
        if (! is_string($proof) || ! is_string($envelope['enrollment_hash'] ?? null)
            || ! hash_equals(hash('sha256', $proof), $envelope['enrollment_hash'])) {
            $this->invalidEnvelope();
        }
        try {
            $claims = json_decode(Crypt::decryptString($proof), true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->invalidEnvelope();
        }
        if (! is_array($claims) || count($claims) !== 6 || ($claims['version'] ?? null) !== 1
            || ($claims['purpose'] ?? null) !== 'offline-write-only'
            || ! is_string($claims['account_id'] ?? null) || ! hash_equals($identity, $claims['account_id'])
            || ! is_string($claims['key_id'] ?? null) || ! hash_equals($input['key_id'], $claims['key_id'])
            || ! is_int($claims['issued_at'] ?? null) || ! is_int($claims['expires_at'] ?? null)
            || $claims['issued_at'] <= 0 || $claims['issued_at'] > now()->getTimestamp() + 60
            || $claims['expires_at'] <= $claims['issued_at']) {
            $this->invalidEnvelope();
        }
        // Expiry stops new client-side preparation. A legitimately sealed pending
        // report can still recover after expiry, with its live authenticated owner.
    }

    /** Explicit clean-install setup only. Never used by a request or a restore path. */
    public function provisionNewInstallation(): void
    {
        $this->withKeyLock(function (string $path): void {
            if (file_exists($path) || DB::table('offline_recovery_keys')->where('id', 'primary')->exists()) {
                $this->unavailable();
            }
            $options = [
                'config' => config_path('offline-openssl.cnf'),
                'private_key_bits' => 4096,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ];
            $key = openssl_pkey_new($options);
            $pem = '';
            if ($key === false || ! openssl_pkey_export($key, $pem, null, $options)) {
                $this->unavailable();
            }
            $ciphertext = Crypt::encryptString($pem);
            $temporary = $path.'.new-'.bin2hex(random_bytes(12));
            $handle = @fopen($temporary, 'xb');
            if ($handle === false) {
                $this->unavailable();
            }
            try {
                if (fwrite($handle, $ciphertext) !== strlen($ciphertext) || ! fflush($handle)
                    || (function_exists('fsync') && ! fsync($handle))) {
                    $this->unavailable();
                }
            } finally {
                fclose($handle);
            }
            @chmod($temporary, 0600);
            if (file_exists($path) || ! @rename($temporary, $path)) {
                @unlink($temporary);
                $this->unavailable();
            }
            $this->registerIdentity($key);
        });
    }

    private function invalidEnvelope(): never
    {
        throw ValidationException::withMessages(['wrapped_key' => __('offline.errors.INVALID_DATA')]);
    }

    private function unavailable(): never
    {
        throw new RuntimeException('Local report recovery is unavailable. Restore the established recovery material.');
    }

    private function privateKey(): OpenSSLAsymmetricKey
    {
        return $this->withKeyLock(function (string $path): OpenSSLAsymmetricKey {
            // Absence and zero length are failures, including when no registry row exists.
            // A GET request must never turn loss of recovery material into a new identity.
            $ciphertext = is_file($path) ? @file_get_contents($path) : false;
            if (! is_string($ciphertext) || $ciphertext === '') {
                $this->unavailable();
            }
            try {
                $key = openssl_pkey_get_private(Crypt::decryptString($ciphertext));
            } catch (Throwable) {
                $this->unavailable();
            }
            if ($key === false) {
                $this->unavailable();
            }
            $this->registerIdentity($key);

            return $key;
        });
    }

    private function registerIdentity(OpenSSLAsymmetricKey $key): void
    {
        $details = openssl_pkey_get_details($key);
        if (! is_array($details) || ($details['bits'] ?? 0) !== 4096 || ! is_string($details['key'] ?? null)) {
            $this->unavailable();
        }
        $identity = hash('sha256', $details['key']);
        DB::table('offline_recovery_keys')->insertOrIgnore([
            'id' => 'primary', 'key_id' => $identity, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $registered = DB::table('offline_recovery_keys')->where('id', 'primary')->value('key_id');
        if (! is_string($registered) || ! hash_equals($registered, $identity)) {
            $this->unavailable();
        }
    }

    private function withKeyLock(callable $operation): mixed
    {
        $path = config('offline.recovery_key_path');
        if (! is_string($path) || $path === '') {
            $this->unavailable();
        }
        $directory = dirname($path);
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            $this->unavailable();
        }
        $handle = @fopen($path.'.lock', 'c+b');
        if ($handle === false) {
            $this->unavailable();
        }
        try {
            if (! flock($handle, LOCK_EX)) {
                $this->unavailable();
            }

            return $operation($path);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

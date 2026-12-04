# Security design – Encrypted Evidence Vault

## Threats considered

| Threat | Defence |
|---|---|
| Someone copies the database | MySQL holds only metadata and **wrapped** keys. Without `EVIDENCE_MASTER_KEY` nothing decrypts. |
| Someone copies `storage/` | Files are ciphertext (`.tuev`), named by random 256-bit keys, not by user, report or filename. |
| A stored file is modified, truncated or swapped | libsodium secretstream authenticates every 64 KB chunk and marks the last one FINAL. Any change fails with HTTP 409. The whole file is verified **before** the first byte is sent, so a tampered file is never partly shown. |
| A wrapped key is copied onto another row | Wrapped keys are bound (AEAD associated data) to the evidence UUID, the key id and the purpose (`original` / `watermark`). |
| Malicious upload (script renamed `.jpg`, polyglot) | Type comes from `finfo` magic bytes; extension must match; images must have valid dimensions; PDFs must start with `%PDF-`. Files are never served from `public/`, and responses carry `X-Content-Type-Options: nosniff`. |
| Guessing URLs (IDOR) | UUIDs in every URL; policy returns **404** to non-owners so existence is not revealed. |
| Location leak from photos | The watermarked view copy is re-encoded by GD, which drops EXIF including GPS. The original is kept unchanged as evidence. |
| Leaked screenshots | Server-side watermark on photos, plus an on-screen overlay naming the viewer's email and time on every preview. |
| Double submit / network retry | `Idempotency-Key` (header or hidden form field) with a unique DB index. |
| Repudiation ("I never downloaded it") | Append-only `evidence_access_logs`. |
| Disk filling / DoS | Per-type size limits, 20 files per report, throttling (20 uploads/min). Streaming keeps memory at about 64 KB per request. |
| Header injection via filenames | Download names are generated (`evidence-xxxxxxxx.ext`), never taken from input. Display names strip control and bidi-override characters and are always escaped. |

## Key handling

- `EVIDENCE_MASTER_KEY` is a base64 32-byte key, created by `php artisan evidence:key`. It is separate from `APP_KEY`.
- Each file and each view copy gets its own random data key, wrapped with XChaCha20-Poly1305 (random 192-bit nonce).
- `key_id` is stored per row so a future key rotation knows which key wrapped which file.
- **Back up the master key.** If it is lost, stored evidence cannot be recovered. Never commit `.env`.

## Known limits (stated honestly)

- PHP writes each upload to its temp folder in plaintext for the duration of the request; PHP deletes it afterwards. No other plaintext copy is written.
- Server-side watermarking is for photos only. PDFs and videos are shown with the on-screen overlay, because watermarking them needs extra tools (Imagick/Ghostscript, FFmpeg) that a default XAMPP install does not have.
- The on-screen overlay is a deterrent, not DRM.
- Video preview is a streamed response without HTTP Range support, so seeking in long videos may be limited in some browsers.
- Evidence is soft-deleted (kept for retention) and erased by `evidence:purge` after 30 days by default.

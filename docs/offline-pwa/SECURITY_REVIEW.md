# Security and privacy review

- Local storage uses Web Crypto AES-GCM (256-bit) with PBKDF2 SHA-256, 600,000 iterations in the inspected storage source, random salts/nonces and authenticated context. Passphrases are separate from citizen login passwords. Locking hides decrypted UI; JavaScript cannot guarantee physical memory erasure.
- Guest vaults and account vaults are separate. Association requires unlocked guest data, authenticated server-confirmed account, destination vault passphrase and explicit consent. Existing vaults cannot be overwritten. Backend authorization tests enforce expected owner and reject cross-account operations.
- Synchronization requests are versioned, validated and idempotent. Receipt and upload failures are covered by rollback tests. Server evidence reuses the existing authenticated encrypted vault and integrity checks; the manual preview displayed watermark, SHA-256 and custody records.
- Service worker caches reviewed public shell assets, not private report/API responses. Browser tests verify approved cache assets and offline fallback. Sensitive data must not enter logs, URLs, public summaries or review packages.
- A reconnect must never itself submit or publish a report. Submission requires explicit confirmation; publication uses the existing administrator approval workflow.
- Browser storage can be cleared or evicted, and forgotten passphrases cannot be recovered. No claim of total anonymity, permanent storage or production security certification is made.

## Outstanding checks / limitations

Manual cross-account vault visibility and wrong-passphrase rejection passed; deeper cross-account operations are covered by backend tests. The full guest-to-submission browser journey was demonstrated manually, not covered as a single automated end-to-end scenario. Automatic reconnect-trigger behavior remains unconfirmed independently. Bangla UI was visually checked; a Bangla toast was not separately captured. An intermittent HTTP 429 occurred at login and later cleared; root cause not established. Do not disable throttling to conceal it. The project is a fictional-data student prototype; real deployment requires independent privacy and security assessment.

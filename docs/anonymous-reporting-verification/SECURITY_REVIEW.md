# Security and privacy review

| Threat | Control |
|---|---|
| Reporter identity in public HTML/JSON | Server-side label only (`PublicReporterLabel`); public API never had reporter fields; regression tests scan HTML and JSON for name, email, `user_id`, `TU-VER-`. |
| Linking anonymous reports | No stable public pseudonym. |
| Badge revealing identity | Public badge only when the citizen chose Verified Citizen attribution AND is verified now; it never shows a name. Revocation falls back to Anonymous Citizen. |
| Self-assigned badge | `citizen_verified_at` not fillable; only `VerificationReviewService` sets it inside a transaction; tests cover mass assignment and register-form injection. |
| Malicious upload | finfo MIME (not browser type), extension must match, `getimagesize` dimension + 30 MP cap before decode, GD decode, re-encode. SVG/HTML/PDF/EXE/GIF refused. 5 MB limit. |
| Hidden data in images | Re-encoding drops EXIF/GPS and trailing bytes; only the sanitized copy is stored. |
| Stolen DB dump | Only wrapped keys; no images, no NID numbers. |
| Stolen `storage/` | Ciphertext only, random names. |
| Tampering / truncation | secretstream authenticates every chunk + FINAL tag; SHA-256 re-checked; whole file verified before sending → 409. |
| Key confusion | Separate `IDENTITY_VERIFICATION_KEY`, separate AEAD domain string, separate folder. `APP_KEY` untouched. |
| IDOR | UUIDs; policies return 404 to other citizens; admin document access re-authorized on every request. |
| Self-review | Blocked in policy and service. |
| Concurrent decisions | `SELECT … FOR UPDATE` + `version` check + allowed-transition table; unique `active_lock` blocks duplicate active requests even under race. |
| Caching of NID | `no-store`, `Pragma: no-cache`, CSP `sandbox`, `nosniff`, `noindex`; fetched by explicit click, Blob URL revoked on close; no localStorage, no service worker, no offline queue. |
| CSRF / XSS / SQLi | Laravel CSRF on all forms, Blade escaping, Eloquent bindings, Form Requests. |
| Logs | Expected errors are not logged; 5xx logs contain only a translation key; test checks logs contain no image text or vault path. |
| Notifications | Only the new status and a link; no document data. |
| Abuse | Throttles: upload 5/10 min, decisions 20/min, document 30/min. |

## Limits we do NOT claim

- Anonymous reports are not untraceable; administrators and the server operator can link a report to its account.
- Visual review does not prove a government-certified identity. No OCR, AI or NID database is used.
- The viewer watermark and no-store headers do not prevent screenshots.
- PHP keeps the raw upload in its temp folder during the request (deleted by PHP afterwards).
- Deleting a file does not guarantee physical erasure or removal from backups.
- A compromised server or administrator account is out of scope.
- Use HTTPS outside local development. Real NID collection should stay disabled until the project has governance approval.

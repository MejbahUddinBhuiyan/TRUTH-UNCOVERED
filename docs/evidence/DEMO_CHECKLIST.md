# Demo checklist – Evidence Vault

1. Log in as `citizen-demo@example.test` / `password`.
2. My Reports → open a **draft** report → **Open Evidence Vault**.
3. Upload a photo. Show the success message and the "Watermarked view copy" badge.
4. Open it: watermarked preview with your email overlaid. Show the chain-of-custody list.
5. Download the original and show it is the unchanged photo.
6. Open `storage/app/private/vault/` in VS Code: only random `.tuev` names, unreadable bytes.
7. In phpMyAdmin, show `evidence_items`: no file content, only a wrapped key.
8. Rename a text file to `.jpg` and upload it: rejected.
9. Switch to বাংলা: the vault pages are fully Bangla.
10. Log in as `citizen-peer@example.test`, paste the evidence URL: 404.
11. Run `php artisan evidence:verify`: all OK. Edit one `.tuev` byte, run again: FAILED; the page shows 409.
12. Submit the report: delete button disappears (evidence locked).
13. Run `php artisan test --filter=Evidence`.

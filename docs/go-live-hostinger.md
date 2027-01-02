# Go-live checklist (Hostinger)

Moving `https://hardwarecity.com.sg` from the old code to this upgraded app, which runs on staging at `https://new.hardwarecity.com.sg`.

More detail: [upgrade-notes.md](upgrade-notes.md) and [cutover.md](cutover.md) (written for cPanel; the steps are the same in hPanel).

**Golden rules**

- Put the new app in a **new folder**. Don't copy over the old live files; the old folder is your rollback.
- Pick a quiet hour (Singapore night).
- Never run `php artisan app:scrub-staging` or `php artisan migrate:fresh` on live. They destroy real data.

---

## 1. A few days before

- [ ] All tests on staging pass: browse, search, cart, coupon, checkout, every payment method, register, login, password reset, admin, mobile app.
- [ ] Note how staging is set up in hPanel: its folder, how the domain reaches `public/`, PHP version, PHP extensions and the cron command. Live should match.
- [ ] Check you can use **SSH / Terminal** (hPanel > Advanced > SSH Access). The `php artisan` commands below need it, or a one-off cron job.
- [ ] Rotate exposed passwords and keys (upgrade-notes.md, section 1). Put new values only in `.env` or the admin.
- [ ] Tell the sync partner to send the `X-Api-Key` header, and agree the punchout secret with the buyer (upgrade-notes.md, section 7).
- [ ] Look in the live site's folder for files added by hand that aren't in this project (Google verification files, downloads, extra pages). List them to copy across.

## 2. Backup (same day)

- [ ] Export the live database (hPanel > Databases > phpMyAdmin > Export).
- [ ] Download or zip the whole live site folder, including `.env` and `public/uploads`.
- [ ] Write down the current PHP version, document root and cron line.

## 3. Upload the new app (live keeps running)

- [ ] Upload the project to a new folder, for example `hwc_l13`, with `vendor/` and `public/build/`.
- [ ] **Do not upload:** `.env`, `.env.smoke`, `.env.testing`, `.git`, `.claude`, `node_modules`, `tests`, `public/.logs`, `bootstrap/cache/*.php`, local files in `storage/logs` and `storage/framework`.
- [ ] Make sure `storage/` (with `framework/cache`, `framework/sessions`, `framework/views`, `logs`) and `bootstrap/cache/` exist and are writable.

## 4. Live `.env`

Start from the **old live `.env`**, copy it into the new folder, then change:

- [ ] `APP_ENV=production`
- [ ] `APP_DEBUG=false`
- [ ] `APP_URL=https://hardwarecity.com.sg` (check it isn't the staging address)
- [ ] `USE_LIVE_MEDIA=false`
- [ ] `LOG_LEVEL=warning`
- [ ] `QUEUE_CONNECTION=database`
- [ ] `CACHE_STORE=file` (replaces `CACHE_DRIVER`)
- [ ] `SESSION_DRIVER=file`
- [ ] `MAIL_SCHEME=smtps` for port 465, empty for 587 (replaces `MAIL_ENCRYPTION`)
- [ ] `PAYMENT_VERIFICATION_MODE=enforce`, `MOBILE_PRICING_MODE=enforce`
- [ ] Add `INTEGRATION_API_KEY`, `PUNCHOUT_SHARED_SECRET`, `STRIPE_WEBHOOK_SECRET`, `SANCTUM_TOKEN_EXPIRATION`

**Keep:** `APP_KEY`, `DB_*` (the live database), mail login, `IMG_URL`, `FUEL_SUBCHARGE`, `HANDLING_PER`, captcha keys.

## 5. Switch (the short downtime)

- [ ] In the **old** folder: `php artisan down`
- [ ] Take one more database export (it includes the latest orders).
- [ ] Copy the **live** `public/uploads/` into the new folder's `public/uploads/`. Live has the newest pictures.
- [ ] Copy the hand-added files you listed in step 1 into `public/`.
- [ ] In the new folder: `php artisan migrate --force` (only adds tables and columns).
- [ ] Point the domain at the new folder's `public/`, the same way staging is set up. Never at the project root: `.env` could be exposed.
- [ ] Set PHP **8.3** for the domain, with the same extensions as staging. For smaller pictures, `gd` must support WebP. Keep OPcache on.

The database indexes are already on the live database (added 2027-01-02). Don't run `docs/sql/add-indexes.sql` again.

## 6. Finish

- [ ] `php artisan storage:link`
- [ ] `php artisan optimize`
- [ ] `php artisan images:webp --limit=2000` to make the smaller pictures straight away (repeat until it reports 0 made). Otherwise the cron does 300 every 15 minutes.
- [ ] Cron (hPanel > Advanced > Cron Jobs, every minute). Use the PHP path from your working staging cron, with the **new live folder**:
  ```
  * * * * * cd /home/<user>/<new-folder> && php artisan schedule:run >> /dev/null 2>&1
  ```
  Remove or update the old live cron line.
- [ ] Wait two minutes, then `php artisan app:preflight`. No **FAIL** rows.
- [ ] Admin > Payment Methods: gateways in **live** mode with the rotated keys.
- [ ] Stripe dashboard (live mode): webhook `https://hardwarecity.com.sg/api/webhooks/stripe` for `payment_intent.succeeded`. Put its secret in `.env`, then `php artisan config:cache`.

Run `php artisan optimize` again after any `.env` change, and after using `/admin/clear/all`.

## 7. Test the live site

- [ ] `https://hardwarecity.com.sg/robots.txt` shows `Disallow:` with nothing after it.
- [ ] `https://hardwarecity.com.sg/.env` does **not** show the file.
- [ ] Home, category, brand, search, product pages; pictures and videos show.
- [ ] Register, login, forgot password (the email arrives within a few minutes).
- [ ] Add to cart, checkout, **one real small card payment**, then refund it in Stripe.
- [ ] Admin: sign in, open the new order, upload a test picture, then delete it.
- [ ] The current mobile app: login, browse, order.
- [ ] Punchout and the sync partner, if used.
- [ ] Chat icon appears after scrolling; Google Analytics Realtime shows your visit.

## 8. First day

- [ ] Check `storage/logs/` for errors and `PAYMENT VERIFICATION FAILED`.
- [ ] `php artisan queue:failed` is empty.
- [ ] New orders show correctly in admin.
- [ ] Re-run the customer's speed and accessibility test on the live site.

## Rollback (if something serious breaks)

1. Point the domain back at the old folder and restore the old PHP version.
2. Restore the old cron line, and run `php artisan up` in the old folder.
3. Leave the database as it is; orders taken by the new app stay. Don't import the backup unless data is damaged, because you would lose newer orders.
4. Copy pictures uploaded since the switch from the new `public/uploads/` to the old one.

## Still open after go-live

- The old mobile app addresses accept any customer ID without login. Calls are limited and logged; the full fix is moving the app to API v2.

# Nasenyi Accommodation

The hospitality module runs in the existing Laravel application. Public pages live under `/accommodation`. Staff access starts at `/admin/accommodation`.

## Implementation checklist

- [x] Public landing page, room search, room details and availability calendars
- [x] Date-based inventory, rate rules, reservation holds and checkout
- [x] Airport transfers, capacity-limited meal bookings and packages
- [x] Separate payment ledger, verified hosted Pesapal flow, invoices and receipts
- [x] Staff dashboard, inventory, reservations, schedules, content and permissions
- [x] Secure guest access, booking requests, email outbox and shared admin notifications
- [x] Automated feature coverage and deployment instructions

## Set up an isolated preview

Use a separate SQLite file whose name includes `nasenyi-accommodation-preview` and set `APP_ENV=local`. Run `php artisan migrate --seed` and then `php artisan db:seed --class=AccommodationPreviewSeeder`. The preview seeder is restricted to the isolated SQLite environment and adds illustrative inventory only. Create a preview staff account with `php artisan nasenyi:admin`.

## Release on the server

1. Back up the production database and uploaded images. Preserve the installed app key, existing environment, and credentials when switching releases. The app key protects encrypted guest details and signed access.
2. Build the release using the same PHP and Node versions as the existing app. Run `composer install --no-dev --optimize-autoloader`, `npm ci` and `npm run build`. Ship the generated Vite manifest and assets together.
3. Run `php artisan migrate --force` before enabling the release. This migration adds dedicated accommodation tables. The production release does not require any seed command. Verify that PHP can write to its storage directories and that public storage is available.
4. Run `php artisan schedule:run` each minute and supervise `php artisan queue:work --queue=accommodation,visitor-notifications,default --tries=3`. Holds and pending notices are checked each minute. Guest reminders use East Africa Time. Use the existing authenticated mail transport and test guest mail before launch.
5. Enter approved room photos, inventory, nightly rates, transfer routes, meal capacities, booking and cancellation terms, contact details and guest privacy information in Accommodation administration. Publish those records after approval. The mockup’s prices and amenities were illustrative and are excluded from production data.
6. For online payment, use a public HTTPS `PESAPAL_PUBLIC_URL` and the existing encrypted or environment-based merchant credentials. Register the dedicated accommodation endpoint with `php artisan accommodation:register-ipn`, then place the returned ID in `PESAPAL_ACCOMMODATION_IPN_ID`. Enable hosted payment in Accommodation settings after successful sandbox reconciliation. The donation IPN and ledger stay in their existing paths. Test the callback and IPN on the registered public host before enabling real charges.
7. Keep guest reservation links, checkout, payment callbacks, documents and staff pages out of shared caches. Serve them over HTTPS. Do not cache signed links, query strings or other private responses.
8. For rollback, switch to the previous application and matching assets and leave the additive accommodation tables in place. A migration rollback removes the accommodation tables and their records. Preserve and export any real reservations before considering a schema rollback.

## Operational boundaries

- Pending holds expire automatically. A verified payment received after expiration is flagged for reconciliation, and the expired reservation stays expired. Refund recording documents an external transaction that finance has already made.
- Guests can review bookable meal or transfer add-ons and add them to a confirmed stay. Date changes for bundled services and cancellation requests go to authorised staff. Travel and dietary notes are shown only in the staff screens that need them. Finance exports exclude guest details.
- Staff can set a notification recipient and a retention period for guest details on expired or cancelled reservations without payment records. Automated removal is disabled by default.
- Transfer times are allocation windows used for scheduling. Flight monitoring and certifications require verified integrations or operating information.

# Phase One

The Laravel administration now has a website dashboard, visitor analytics, a notification centre, an activity log and a separate Blog Display editor. The supplied accommodation screens are the design reference for a future booking module.

## Implementation checklist

- [x] Shared dashboard layout and responsive navigation
- [x] Opt-in visitor analytics, date filters, visitor detail, CSV and printing
- [x] Staff audit log, session notifications and scheduled email digests
- [x] Post scheduling, previews, revisions, duplication, trash and multi-select actions
- [x] Independent homepage and Updates display settings

## Local verification

Run `php vendor/bin/phpunit` against SQLite using the testing environment. Use a separate SQLite file for interactive development. Seed only a development database. Use the project's `nasenyi:admin` command to create a local administrator from a private password prompt, then sign in at `/admin/login`.

## Server release

1. Copy or deploy the release using the host's existing deployment workflow. Keep its environment variables and database connection. Install PHP dependencies for production and build the frontend with `npm ci` and `npm run build`. Include the generated `public/build` manifest and assets in the release.
2. Back up the production database and run `php artisan migrate --force` before serving the new code. The new migration adds analytics and revision tables and optional post fields. Existing sites do not need to run a seeder.
3. Run the Laravel scheduler once per minute using the host's cron or scheduler. Use `php artisan schedule:run` from the application directory. Run a supervised `php artisan queue:work --queue=visitor-notifications,default` for visitor email and other database jobs. New-session mail is queued as soon as the visit is recorded. Configure an outgoing SMTP relay or mail provider and add recipients in Visitor Analytics settings. Use `VISITOR_ANALYTICS_MAILER=smtp` to select SMTP specifically for visitor notifications.
4. Serve over HTTPS. Bypass the CDN cache for `/visitor-analytics` POST and for authenticated `/admin` traffic. Forward the request origin and cookies on analytics POSTs. Cached public pages can still record visits because the tracking request runs independently after browser consent.
5. At hosts using a reverse proxy, configure `TRUSTED_PROXY_IPS` with the addresses or CIDR ranges owned by the deployment. The app accepts the Cloudflare country header only when its immediate connection matches an exact address in `ANALYTICS_COUNTRY_PROXY_IPS`. Leave the latter empty when the edge does not verify the country header. Reports show Unknown for unavailable locations.

Visitors can decline or change their choice from Privacy preferences. The collector stores a random browser reference, public route paths, broad browser and device information, an optional country and referral information. Analytics keeps records for 90 days by default. The scheduler purges data using the configured retention period.

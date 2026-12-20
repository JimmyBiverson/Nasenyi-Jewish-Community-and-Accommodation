# Nasenyi accommodation and reservations guide

## Guest workflow

- Open **Accommodation** to explore the rooms, dining menu, transport, itineraries, gallery, and booking policy.
- For an available room, choose dates and guests, add optional services, and review the total. The standard room rate is USD 22 per night. The standard confirmation deposit is 30%, with the balance due 72 hours before arrival in East Africa Time. Reservations made within 72 hours require full payment to confirm.
- With offline payment instructions enabled, **Complete booking** creates a pending request. Staff confirm it after recording the required payment. With Pesapal enabled, guests enter payment details at Pesapal.
- Use **My booking** to request a secure email link, download documents, or request a cancellation, refund, or modification. A refund request goes to staff for review and processing.
- Use **Packages** or **Airport transfers** to request an itemised quotation. These requests do not create a paid reservation.

## Edit accommodation in admin

Sign in at **/admin/login** with your existing administrator account. Open **Accommodation** in the sidebar. The options shown depend on your role.

| Area | How to update it |
| --- | --- |
| Rooms and inventory | Create a room type with an approved rate, occupancy, amenities, and real photographs. Publish the type and add each physical unit under **Inventory** with status **Ready**. The two illustrated sample room types are display examples. |
| Dining menu | Open **Dining menu**. Tick **Show as a dish in the dining menu**, enter its section and UGX price, add a description and photo, then publish it. **Meal packages** are separate bookable add-ons with daily capacity and availability. |
| Travel itineraries | Open **Travel itineraries** to edit the title, photograph, duration, room-only rate, inclusions, and programme. Enter one programme line in the form **Friday \| Guest welcome**. Use **Bookable bundles** when offering configured rooms and bookable add-ons together. |
| Airport transfers | Open **Transport quotations** for the services that invite a quote. Use **Transfer routes**, **Vehicles**, and **Drivers** for priced and scheduled services. |
| Banners and section images | Open **Page and package photos** and edit the existing entry for the page or section. Keep its public address so it stays attached. The home slideshow can use the photo addresses in **Accommodation → Settings**. |
| Gallery | Open **Gallery**, select a category, upload a photo and publish. Use an HTTPS video link for the **Videos** category. |
| Guest operations | Open **Bookings** to see requests, hold status, and payment history. Finance staff can record payments and processed refunds. Staff can record a verified written agreement if check-in is allowed with an outstanding balance. |

You can upload a photo or enter its public address. Add a description for screen readers. Use the photo source field for illustrative images so visitors can see the original source. Replace or clear the source when changing the photograph. The site includes original community photographs and licensed stock examples. The attached dining menu and travel brochure remain downloadable source documents. The pricing and text shown on the website come from the admin records after the showcase has been installed.

## Notifications and quotations

Website enquiries are stored in **Inbox**. Open the request, prepare an itemised quote, and use the guest’s email link to reply. Bookings, quotations, and verified donation updates also appear in **Notifications**, with links to their records. The main dashboard refreshes the recent website notifications and the unread count. Staff notifications go to **info@nasenyijewishcommunity.or.ug**. Visitors must allow analytics before a website visit can generate a visitor alert.

Email status appears beside each website notification. **Pending** means it is waiting for the worker. **Sent** means the configured mail transport accepted it. **Failed** means the configured retries were exhausted. Fix the transport, then use **Retry email** in **Notifications**. The notification record is available in admin while email delivery is being configured.

## Enable Pesapal

Use an approved Pesapal API 3.0 merchant account. Confirm the public HTTPS site URL and supported payment currencies. Set the environment and enter the consumer key and consumer secret through a secure server configuration or the existing admin Pesapal settings. Register distinct GET IPNs for donations and accommodation. The accommodation command prints its registration ID.

    php artisan accommodation:register-ipn

Set **PESAPAL_ACCOMMODATION_IPN_ID** on the server, and enable hosted Pesapal payment under accommodation settings. Test the deposit, balance, and callback in the sandbox before switching to the production merchant environment. Pesapal must be able to reach both IPNs over the internet. [Pesapal authentication](https://developer.pesapal.com/how-to-integrate/e-commerce/api-30-json/authentication) · [IPN registration](https://developer.pesapal.com/how-to-integrate/e-commerce/api-30-json/registeripnurl)

## Enable email

Use the authorised outgoing SMTP host, port, security mode, username, and password or app password from your email provider. The provider must allow the chosen From address. Enter secrets in the server’s private configuration. Typical settings are **MAIL_MAILER=smtp**, **MAIL_HOST**, **MAIL_PORT**, **MAIL_SCHEME**, **MAIL_USERNAME**, **MAIL_PASSWORD**, and **MAIL_FROM_ADDRESS**. The provider’s instructions determine the port and security mode.

Run a supervised Laravel worker for the site’s queues. Run the scheduler every minute for reminders and retries. Restart workers after deployment or configuration changes. Send a test from the public contact form and verify the actual inbox receives it before relying on live delivery. [Laravel queues](https://laravel.com/php/docs/13.x/queues) · [Laravel scheduler](https://laravel.com/php/docs/13.x/scheduling)

    php artisan queue:work --queue=website-alerts,accommodation,visitor-notifications,default
    php artisan schedule:run

## Installation on the hosting server

Deploy the branch, build the frontend assets, and point the web root at **public**. Apply the migrations to the existing Nasenyi database. To install the illustrated starting catalogue on that database, run the showcase seeder explicitly. It inserts missing catalogue entries and enables offline booking instructions and visitor email notifications. Existing catalogue edits are preserved on a rerun. Copy the public upload storage when moving hosts so admin-uploaded photos remain available.

    npm run build
    php artisan migrate --force
    php artisan db:seed --class=HospitalityShowcaseSeeder --force

Set **APP_URL** to the final HTTPS address. Keep **APP_DEBUG** disabled. Confirm the public routes, admin access, outbound SMTP delivery, and Pesapal IPNs on the hosted instance.

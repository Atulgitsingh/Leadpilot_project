# LeadPilot — Core PHP + MySQL

This is a runnable Core PHP starter project. It includes server-side login, MySQL storage, lead CRUD, filtering, duplicate removal by phone, Excel export, admin/member roles, account expiry, AI-generated WhatsApp campaigns through the official WhatsApp Cloud API.

## Requirements
- XAMPP (Apache + PHP 8.1+ + MySQL/MariaDB) or equivalent
- VS Code
- Browser

## Install on XAMPP
1. Extract the `LeadPilot_CorePHP` folder.
2. Copy it into `C:\xampp\htdocs\` (Windows) or your web server document root.
3. Start **Apache** and **MySQL** from XAMPP Control Panel.
4. Open `http://localhost/phpmyadmin`.
5. Create/import the database by using **Import** and selecting `database/schema.sql`. The SQL creates database `leadpilot`.
6. Open `config/config.php` and set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` for your MySQL installation.
7. Visit `http://localhost/LeadPilot_CorePHP/setup_admin.php`.
8. Create the first administrator account (use a strong password of at least 10 characters).
9. Sign in at `http://localhost/LeadPilot_CorePHP/login.php`.

## Run in VS Code
Open the whole folder in VS Code. PHP files must be served by Apache/PHP; opening `index.php` directly as a file will not run PHP. Use XAMPP and visit the localhost URL above.

## Included
- Login/logout with PHP sessions and password hashing
- Admin and member roles
- Admin can create/deactivate users and set optional validity date
- Leads: add, edit, delete (admin), filter and search
- Duplicate removal by matching phone number (admin)
- Excel-compatible .xls workbook export
- Sample business-search results, which can be saved as leads
- AI-personalized approved-template campaigns through Meta WhatsApp Cloud API
- Basic PHP template message generator (not an AI API)
- Location summary page
- Prepared SQL statements, CSRF tokens, output escaping and basic activity logging

## Important feature boundaries
This project is **Core PHP**, not Laravel. It does not use a live Google Search/Places integration or live Bing map. The search page deliberately shows sample results until you configure a legitimate business-data provider. The map page shows location counts only. The WhatsApp Studio generates personalized message text using the configured OpenAI API and sends it through the official Meta WhatsApp Cloud API using an approved template. External APIs need separate credentials and applicable permissions/consent.

## Before production
- Change default database credentials and use a least-privilege DB user.
- Serve over HTTPS.
- Remove or restrict `setup_admin.php` after creating the first admin.
- Configure backups, error logging and rate limits.
- Add proper API integrations server-side; never place secret API keys in frontend JavaScript.
- Review privacy, consent and applicable messaging rules before outreach.


## AI WhatsApp automatic sending setup
1. In Meta for Developers, create/configure a WhatsApp Business Cloud API app and obtain a permanent or long-lived access token and Phone Number ID.
2. In `config/config.php`, set `WHATSAPP_ACCESS_TOKEN` and `WHATSAPP_PHONE_NUMBER_ID`. Never share these credentials or commit them to a public repository.
3. Create an OpenAI API key and set `OPENAI_API_KEY` in `config/config.php`. Optionally change `OPENAI_MODEL`.
4. Create and get approval for a WhatsApp message template in WhatsApp Manager. The AI-generated message is passed as a body parameter, so use an approved template with one body placeholder such as `{{1}}` and configure its exact name and language code in the campaign form.
5. Edit each lead and tick the WhatsApp consent checkbox only when that business contact has explicitly opted in. The campaign recipient list includes only opted-in contacts with a phone number.
6. Send a small test campaign first. Review delivery/quality and comply with Meta's messaging rules, opt-out requests and applicable privacy laws.

For an existing database, import `database/upgrade_whatsapp.sql` once in phpMyAdmin. New installs should import the updated `database/schema.sql` instead. Do not run the upgrade file if the `whatsapp_opt_in` column already exists.
The Excel download is SpreadsheetML `.xls`, which opens in Microsoft Excel and other compatible spreadsheet applications. It is not CSV.

## Team accounts and AI WhatsApp Studio
- There is no application-level cap on team accounts. Each account needs a unique email; practical capacity depends on MySQL/server resources. The unsigned auto-increment user ID has a theoretical ceiling of 4,294,967,295.
- The sign-in screen has a refreshed responsive welcome layout.
- The WhatsApp Studio launches AI-personalized approved-template campaigns for selected opted-in leads; the old floating manual message composer has been removed.
- AI generation requires `OPENAI_API_KEY` in `config/config.php` (model defaults to `gpt-4o-mini`). WhatsApp delivery requires the Meta Cloud API credentials and an approved template with one body placeholder (`{{1}}`). The generated message is inserted into that placeholder. The app only targets leads explicitly marked as opted in.


## Public self-registration
- Visitors can open `register.php`, create an account with a unique email and a password of at least 10 characters, and are signed in after successful registration.
- Public registration always creates an active `member` account; visitors cannot select or create an administrator account.
- There is no application-level registration count limit. Practical capacity depends on database/server resources.
- The first administrator must still be created once through `setup_admin.php`.
- Note: this starter project currently stores leads and other workspace records in shared tables, not separate per-user workspaces. Self-registration creates an independent login identity, but does not isolate each user's lead data.


## Incoming WhatsApp AI auto-replies
1. Deploy the app on a public HTTPS domain (Meta cannot call localhost).
2. In `config/config.php`, set `WHATSAPP_WEBHOOK_VERIFY_TOKEN` to a long random value and `WHATSAPP_APP_SECRET` to the App Secret from Meta for Developers. Keep both private. Leave `WHATSAPP_AI_AUTOREPLY_ENABLED` as `true` to enable auto-replies.
3. In Meta for Developers → WhatsApp → Configuration, set the callback URL to `https://YOUR-DOMAIN/LeadPilot_CorePHP/whatsapp_webhook.php` (adjust the path to your install), enter the same verify token, verify the callback, and subscribe to the `messages` webhook field.
4. Ensure `OPENAI_API_KEY`, `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, and `WHATSAPP_API_VERSION` are correct.
5. Run the added `CREATE TABLE` statements in `database/upgrade_whatsapp.sql` on an existing installation. New installs get it from `database/schema.sql`.
6. Incoming text messages are matched to saved lead phone numbers (international digits, country code included). LeadPilot uses AI to draft a short customer-support reply and sends it as a WhatsApp text reply. Meta's customer-service window applies; inbound customer messages open the 24-hour service window.
7. Duplicate webhook events are ignored. `STOP`, `UNSUBSCRIBE`, `CANCEL`, `END`, and `QUIT` add that phone number to a persistent auto-reply opt-out list and are not auto-replied to. Unknown numbers and non-text messages are ignored. Review local privacy, consent, and messaging requirements before production.

The webhook requires PHP cURL, a valid Meta App Secret for signature verification, a publicly reachable HTTPS URL, and the Meta WhatsApp webhook subscription. It does not work on a local-only XAMPP URL.

## WhatsApp Studio compatibility fix
The WhatsApp page now includes a small compatibility migration that creates missing WhatsApp log/inbound tables and adds the missing `businesses.whatsapp_opt_in` column when the database account has the required CREATE/ALTER permissions. It also includes the missing AI generation and approved-template sending helpers. Configure the OpenAI and Meta credentials in `config/config.php` before attempting to send; the page remains viewable when credentials are not configured. Meta webhook auto-replies require a public HTTPS URL and a valid Meta App Secret.

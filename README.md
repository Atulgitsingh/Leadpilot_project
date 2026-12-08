# LeadPilot — Core PHP + MySQL

This is a runnable Core PHP starter project. It includes server-side login, MySQL storage, lead CRUD, filtering, duplicate removal by phone, Excel export, admin/member roles, account expiry, saved WhatsApp drafts and official WhatsApp Cloud API template campaigns.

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
- WhatsApp drafts and automatic approved-template campaigns through Meta WhatsApp Cloud API
- Basic PHP template message generator (not an AI API)
- Location summary page
- Prepared SQL statements, CSRF tokens, output escaping and basic activity logging

## Important feature boundaries
This project is **Core PHP**, not Laravel. It does not use a live Google Search/Places integration, live Bing map, WhatsApp sending, or an AI provider. The search page deliberately shows sample results until you configure a legitimate business-data provider. The map page shows location counts only. WhatsApp page supports drafts and, after Meta Cloud API credentials are configured, sending approved template messages to leads explicitly marked as opted in. The message assistant uses a local PHP template, not a real AI model. External APIs need separate credentials, provider setup, server-side integration and applicable permissions/consent.

## Before production
- Change default database credentials and use a least-privilege DB user.
- Serve over HTTPS.
- Remove or restrict `setup_admin.php` after creating the first admin.
- Configure backups, error logging and rate limits.
- Add proper API integrations server-side; never place secret API keys in frontend JavaScript.
- Review privacy, consent and applicable messaging rules before outreach.


## WhatsApp automatic sending setup
1. In Meta for Developers, create/configure a WhatsApp Business Cloud API app and obtain a permanent or long-lived access token and Phone Number ID.
2. In `config/config.php`, set `WHATSAPP_ACCESS_TOKEN` and `WHATSAPP_PHONE_NUMBER_ID`. Never share these credentials or commit them to a public repository.
3. Create and get approval for a WhatsApp message template in WhatsApp Manager. This integration sends one body parameter (the business name), so the approved template must contain one body placeholder such as `{{1}}`. Enter its exact template name and language code in the campaign form.
4. Edit each lead and tick the WhatsApp consent checkbox only when that business contact has explicitly opted in. The campaign recipient list includes only opted-in contacts with a phone number.
5. Send a small test campaign first. Review delivery/quality and comply with Meta's messaging rules, opt-out requests and applicable privacy laws.

For an existing database, import `database/upgrade_whatsapp.sql` once in phpMyAdmin. New installs should import the updated `database/schema.sql` instead. Do not run the upgrade file if the `whatsapp_opt_in` column already exists.
The Excel download is SpreadsheetML `.xls`, which opens in Microsoft Excel and other compatible spreadsheet applications. It is not CSV.

## Team accounts and floating WhatsApp composer
- There is no application-level cap on team accounts. Each account needs a unique email; practical capacity depends on MySQL/server resources. The unsigned auto-increment user ID has a theoretical ceiling of 4,294,967,295.
- The sign-in screen has a refreshed responsive welcome layout.
- Signed-in pages include a floating AI-styled WhatsApp message composer. It can send a typed free-form text message to a selected opted-in lead using the configured Meta WhatsApp Cloud API.
- The composer is a message-sending interface, not a connected generative AI model. Free-form WhatsApp messages are normally allowed only inside Meta's 24-hour customer-service window; outside it, use an approved template from `whatsapp.php`.


## Public self-registration
- Visitors can open `register.php`, create an account with a unique email and a password of at least 10 characters, and are signed in after successful registration.
- Public registration always creates an active `member` account; visitors cannot select or create an administrator account.
- There is no application-level registration count limit. Practical capacity depends on database/server resources.
- The first administrator must still be created once through `setup_admin.php`.
- Note: this starter project currently stores leads and other workspace records in shared tables, not separate per-user workspaces. Self-registration creates an independent login identity, but does not isolate each user's lead data.


## Company name on registration
- New self-registrations must provide a company name. It is saved on the user account and shown as that account's workspace name in the sidebar.
- For an existing installation, import `database/upgrade_company_name.sql` once in phpMyAdmin before using the updated registration page.
- Existing accounts with no company name continue to work and show the legacy `Nova Agency` workspace label until their company name is populated.
- Company branding is per login account; this update does not create separate data isolation between users.

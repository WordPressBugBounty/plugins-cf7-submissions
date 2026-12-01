=== CF7 Submissions – Securely Store Contact Form 7 Data and Attachments, Reply to the Sender and more ===
Contributors: pluggable, codexpert, mukto90
Donate link: https://pluggable.io/plugin/cf7-submissions
Tags: contact form, contact form 7, contact form 7 submissions, contact form 7 entries, contact form 7 messages
Requires at least: 6.0
Tested up to: 7.0
Stable tag: 0.50
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Save every Contact Form 7 (CF7) submission and file upload to your database. Filter, read, reply and download, even when emails fail.

== Description ==

**Contact Form 7 not sending email? Your messages are still safe.**

Contact Form 7 is one of the most popular form plugins for WordPress, but it does not keep a copy of what your visitors send. Each submission goes out as an email, and then it is gone. If that email fails to send, bounces, lands in spam or gets deleted, the lead is lost for good.

CF7 Submissions fixes that. It saves every Contact Form 7 entry, along with any uploaded files, to your WordPress database right after the form is submitted, whether the notification email goes out or not. You can then view, filter, reply to and manage every message from your dashboard.

No setup and no per-form settings. Activate the plugin and every CF7 form on your site starts saving its entries automatically.

### Why Save Contact Form 7 Submissions?

* **Email is not a backup.** Mail servers fail, SMTP gets misconfigured and spam filters hide real inquiries. A stored copy in your database is always there.
* **Files stay with the message.** Uploaded attachments are kept next to the entry they belong to, not buried in an inbox.
* **One shared inbox for your admins.** Every administrator sees the same list of entries, with clear read and unread status, so no message is answered twice or missed.
* **Your data stays on your site.** Entries are stored in your own WordPress database. Submissions are never sent to another server, and no account or API key is needed. See External Services below for the two optional feedback forms.

### How It Works

1. Install and activate Contact Form 7 and CF7 Submissions.
2. Visitors fill in your forms exactly as before. Contact Form 7 keeps sending its emails as usual.
3. Each submission, including its uploaded files, is saved to your database.
4. Open **Contact > Submissions** to read, filter, reply to, download and delete entries.

### Key Features

**Automatic Contact Form 7 Database Storage**
Every submission from every CF7 form is saved to dedicated database tables. Entries are stored even when Contact Form 7 fails to send the notification email. Nothing to configure.

**Works With Every Field Type**
Text, email, phone, textarea, number, date, dropdown, checkbox, radio and file fields are all saved. Fields with several selected options, such as checkboxes and multi-select dropdowns, are saved as a comma-separated list.

**File Upload Storage and Secure Download**
Files uploaded through your forms are copied to a protected folder and linked to their submission. Fields that accept several files are supported, and files with the same name are renamed so nothing is overwritten. Each entry shows the file name, type and size, with a download link that only administrators can use.

**All Entries in Your Dashboard**
Find the **Submissions** page under the **Contact** menu. The list shows the submission ID, who sent it, the form, the page it came from and the date and time, with sortable columns and pagination.

**Submission Counts on the Contact Forms Screen**
The Contact Forms list gets a **Submissions** column that shows how many entries each form has received. Click the count to see only that form's entries.

**Filter Submissions**
Narrow the list with the **form**, **container page**, **user** and **status** (read or unread) dropdowns, or click a form, page or user name in the list to filter by it. All entries from visitors who were not logged in are grouped under **Guest Users**.

**Detailed Submission View**
Open an entry to see every field and value, the uploaded files, and its details: submission ID, form name, the page it was sent from, the user (or Guest), IP address and date and time. Use the **Older Submission** and **Newer Submission** buttons to move through entries without going back to the list.

**Read and Unread Status**
New entries are highlighted in the list. Opening an entry marks it as read automatically, and you can mark it unread again to come back to it later.

**Unread Count in the Menu**
The **Submissions** menu item shows how many unread entries are waiting, so a new message is noticed on any admin screen.

**Reply From WordPress**
Answer a submitter right from the entry screen. CF7 Submissions finds the email addresses entered in the form and lets you pick one or more recipients, then write a subject and message and send it through WordPress. No copy and paste into an email client.

**Bulk Actions**
Select many entries and mark them as read, mark them as unread or delete them in one go.

**Clean Deletion**
Delete one entry from its screen or many from the list. Deleting a submission also removes its stored data and attached files, after a confirmation prompt, so nothing is left behind on your server.

**Lightweight and Secure**
Built only for Contact Form 7. Every admin action is checked with a nonce and is limited to administrators, uploaded files are kept in a folder that blocks direct access on Apache servers, and downloads go through a guarded handler. Translation ready.

**For Developers**
Hook into storage and the admin screens with `cf7sub_submission_stored` and `cf7sub_list_before`. Override the list and single views by copying them to `<your-theme>/cf7-submissions/`. Return `true` from the `cf7-submissions_delete_data_on_uninstall` filter to remove all tables and files when the plugin is deleted.

### What Gets Saved With Each Submission

* All form field values
* Uploaded files, with their name, type and size
* The form that was used
* The page or post the form was submitted from
* The logged-in user, or Guest for visitors
* The visitor's IP address
* The date and time of the submission

Because entries can include personal data, remember to mention it in your site's privacy policy.

### Who Is It For?

* **Small businesses and freelancers** who cannot afford to miss a lead.
* **Agencies** that manage contact forms on client sites and need a reliable record of every inquiry.
* **Online stores** that collect quotes, returns or support requests through Contact Form 7.
* **Recruiters and HR teams** who receive CVs and cover letters as file uploads.
* **Schools, clinics and event organizers** who collect registrations or bookings through CF7 forms.
* **Anyone** who has ever lost a CF7 message to a failed, bounced or filtered email.

### External Services

CF7 Submissions never sends your form entries anywhere. Two optional feedback features contact the developer's server at codexpert.io, and only when an administrator chooses to use them:

* **Feedback survey.** If you click the button to take part in the survey shown in the dashboard, your name, email address, site URL and the plugin name are sent to `https://codexpert.io/dashboard`.
* **Deactivation feedback.** If you submit the form shown when you deactivate the plugin, your answer and comment are sent with your name, email address, site URL, plugin version and install time. **Skip & Deactivate** sends nothing.

These services are provided by Codexpert, Inc. ([codexpert.io](https://codexpert.io)).

### Requirements

* WordPress 6.0 or later
* PHP 7.4 or later
* [Contact Form 7](https://wordpress.org/plugins/contact-form-7/), installed and active

### Grow Your Site With More Plugins From Our Team

CF7 Submissions is built by [Codexpert](https://codexpert.io). If it helps you keep your leads, these plugins can help you turn them into customers.

#### [EasyCommerce – AI Ecommerce and Online Store Builder](https://wordpress.org/plugins/easycommerce/)

Ready to sell, not just collect inquiries? EasyCommerce is a free ecommerce plugin for WordPress with a built-in AI shopping agent that can search your catalog, answer shoppers and take orders in a chat. Sell physical goods, digital products, subscriptions and software licenses from one plugin, with no transaction fees on the free core.

#### [WC Affiliate – WooCommerce Affiliate Plugin](https://wordpress.org/plugins/wc-affiliate/)

Running a WooCommerce store? Let affiliates bring you more sales. WC Affiliate gives your affiliates a dashboard to track clicks, referrals and earnings in real time, while you control commissions, cookie duration and payouts. Free to start, built only for WooCommerce.

#### [ThumbPress – Image Optimization and Thumbnail Manager](https://wordpress.org/plugins/image-sizes/)

Speed up the pages that hold your forms. ThumbPress compresses images, converts them to WebP and AVIF, removes unused thumbnail sizes, lazy loads images and stops hotlinking. A faster site helps Core Web Vitals, rankings and form conversions. Trusted by over 20,000 WordPress sites.

[See all plugins by Codexpert](https://profiles.wordpress.org/codexpert/#content-plugins)

== Installation ==

1. Upload `cf7-submissions` to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Find the `Submissions` submenu under `Contact` menu of Contact Form 7

== Frequently Asked Questions ==

= How does it work? =

CF7 Submissions seamlessly stores all form submissions and associated files from Contact Form 7 in your WordPress database, eliminating the risk of losing important data. It provides a user-friendly dashboard interface where you can easily manage and organize submissions, including marking them as read/unread and deleting unwanted entries.

= Does it work with other contact form plugins? =

Unfortunately, no. It's developed on top of and compatible with Contact Form 7 only.

= How can I contact the user? =

With CF7 Submissions, you have the option to reply to users directly from the submission view screen in the dashboard. It automatically picks up the email address(es) submitted in the form fields.

= Can I download the attachments submitted by the user? =

Yes. Open the submission and click the file to download it securely.

= What will happen to the files if I delete a submission? =

If you delete a submission, all input data along with the attachment files will be deleted.

= Do I need to set anything up for each form? =

No. Once activated, CF7 Submissions saves entries from all your Contact Form 7 forms automatically. There are no settings to configure.

= Where can I find the saved submissions? =

Go to **Contact > Submissions** in your WordPress dashboard. You can also click the count in the **Submissions** column on the Contact Forms list to see the entries of a single form.

= Will it save submissions that were sent before I installed the plugin? =

No. Contact Form 7 does not keep a copy of past messages, so there is nothing to import. Every submission made after you activate the plugin is saved.

= Contact Form 7 is not sending emails. Will I still get the entries? =

Yes. Entries are saved whether the email is sent or fails, so messages that never leave your server, bounce, land in spam or get deleted from your inbox are all kept in your dashboard. You should still fix your mail setup, for example with an SMTP plugin, so you get notified of new entries.

= Are spam submissions saved? =

No. Submissions that Contact Form 7 or its spam protection (such as reCAPTCHA or Akismet) flags as spam are not saved.

= Does it change the emails Contact Form 7 sends? =

No. Contact Form 7 keeps sending its emails exactly as before. CF7 Submissions only saves a copy of each entry.

= Who can see the submissions? =

Only users who can manage site options, which by default means Administrators.

= Are uploaded files safe? =

Uploaded files are copied to `wp-content/uploads/cf7-submissions`, and the folder is protected with an `.htaccess` file so they cannot be opened by direct link on Apache servers. Administrators download them through a protected download link. If your site runs on Nginx, add a rule to deny direct access to that folder.

= What information is stored with each submission? =

All form field values, uploaded files, the form, the page it was submitted from, the user ID of a logged-in visitor, the visitor's IP address and the submission time. Since this can include personal data, mention it in your privacy policy.

= Can I export submissions to CSV or Excel? =

Not at the moment. Submissions can be viewed, filtered, replied to and deleted from the dashboard.

= What happens to my data if I uninstall the plugin? =

Your saved submissions and uploaded files are kept in the database and in the uploads folder, so you do not lose them by accident. Delete the submissions from the dashboard before uninstalling if you want them removed, or let a developer return `true` from the `cf7-submissions_delete_data_on_uninstall` filter to remove everything on deletion.

= Is CF7 Submissions free? =

Yes. All features listed on this page are free.

== Screenshots ==

1. Submissions list with form, container, user and status filters, unread highlighting and bulk actions
2. Single submission with form data, uploaded files, submission details and the reply box
3. Reply to the sender from WordPress, with recipients picked from the submitted email addresses
4. Submissions count column on the Contact Forms list, linking to each form's entries

== Changelog ==

= v0.50 — 2026-12-01 =

NEW:

- **Submissions are saved even when Contact Form 7 fails to send its notification email**
- **Unread submission count** shown next to the Submissions menu
- Contact Form 7 is declared as a required plugin
- Notice on the plugin's screens when saved field values belong to no entry, left behind by IPv6 submissions that failed to save before this fix

FIXES:

- **Submissions from visitors with an IPv6 address, or behind a proxy that sends several addresses, were not saved.** The IP column is now wide enough and only one valid address is stored
- **Checkbox, radio and multi-select field values were saved empty**
- **Submissions submenu and column missing with Contact Form 7 v6.2+**
- **Attachment download failed on Windows servers**
- **Replying to submitters is now limited to administrators**
- A missing PHP fileinfo extension could break form submission when a file was uploaded
- Reply form reported success when the email could not be sent, and stayed loading on errors
- Bulk actions from the bottom dropdown did nothing, and deleting from the top dropdown skipped the confirmation
- Delete and read/unread actions kept running after redirecting
- A PHP warning on the Submissions screens when a submitting user had since been deleted. The list now shows "Deleted User"
- The database upgrade is locked so two admin requests cannot run it at once, and a one-off background task runs it on sites whose admin is not visited

IMPROVEMENTS:

- **Plugin code rebuilt on a cleaner, modern structure.** Your saved submissions, files and settings are untouched
- All admin database queries now use prepared statements
- Attachment downloads are limited to files inside the plugin's upload folder
- Form Data table on the single submission screen: wider field column, roomier cells, long values wrap and empty values show a dash
- Unused front-end modal assets removed
- Site audit admin notice removed
- The readme now lists the two optional feedback forms that contact codexpert.io
- Readme description and FAQ rewritten

FOR DEVELOPERS:

- New `cf7-submissions_delete_data_on_uninstall` filter to remove tables and uploaded files when the plugin is deleted (data is kept by default)
- New `cf7sub_trust_proxy_headers` filter. Return `false` to record the connecting IP only and ignore client-set proxy headers
- New hooks: `cf7sub_submission_stored`, `cf7sub_list_before`
- The `cf7sub_get_posts` filter is now `cf7-submissions_get_posts`

= v0.28 — 2026-07-03 =
- Compatibility tested with WordPress v70

= v0.27 — 2026-04-15 =
- Compatibility tested with WordPress v6.9

= v0.26 - 2025-06-03 =
- [fix] Plugin search issue fixed

= v0.24 — 2024-05-11 =
- Compatibility tested with WordPress v6.8.1

= v0.23 — 2024-04-20 =
- Plugin search result issue fixed

= v0.22 — 2024-04-17 =
- Compatibility tested with WordPress v6.8

= v0.20 — 2024-03-11 =
- Compatibility tested with WordPress v6.7.2

= v0.19 — 2024-03-11 =
- Fixed notice related to `_load_textdomain_just_in_time` message

= v0.18 — 2024-11-28 =
- Compatibility tested with WordPress v6.7.1

= v0.17 — 2024-11-13 =
- Compatibility tested with WordPress v6.7

= v0.16 — 2024-11-05 =
- Routine maintenance

= v0.15 — 2024-10-21 =
- Routine maintenance

= v0.14 — 2024-10-07 =
- Routine maintenance

= v0.13 — 2024-09-19 =
- Routine maintenance

= v0.12 — 2024-08-13 =
- Compatibility tested with WordPress v6.6

= v0.11 — 2024-02-01 =
- [fix] Correct hook used to insert log

= v0.10 — 2023-08-06 =
- [imp] Warning added for batch deletion
- [fix] SQL error fixed in the database installer
- [imp] Duplicate `install` method removed
- [fix] Submissions count rendering fixed in the list
- [imp] Package updated
- [fix] Showing count for forms with no entries

= v0.9 — 2023-07-01 =
- Initial release

== Upgrade Notice ==

= 0.50 =
Internal rewrite. Saved submissions and files are kept. Back up your site before updating. Developers: the `cf7sub_get_posts` filter was renamed `cf7-submissions_get_posts`.

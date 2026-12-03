=== CF7 Submissions – Save Contact Form 7 Entries to the Database, Manage Leads and Reply ===
Contributors: pluggable, codexpert, mukto90
Donate link: https://pluggable.io/plugin/cf7-submissions
Tags: contact form 7, cf7 database, contact form 7 submissions, form entries, leads
Requires at least: 6.0
Tested up to: 7.0
Stable tag: 0.80
Requires PHP: 7.4
Requires Plugins: contact-form-7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Save every Contact Form 7 submission and file upload to your database, turn senders into leads and reply from WordPress, even when emails fail.

== Description ==

**Contact Form 7 does not save your form submissions. CF7 Submissions does.**

Out of the box, Contact Form 7 (CF7) sends each submission as an email and keeps nothing. If that email fails, bounces, lands in spam or is deleted, the message is gone for good, and so is the person who wrote it.

CF7 Submissions stores every Contact Form 7 entry in your WordPress database the moment the form is sent, together with any uploaded files, whether the notification email goes out or not. Then it helps you act on it:

* **Read and manage** every entry in a **Submissions** list inside your dashboard.
* **Reply** to the sender without leaving WordPress.
* **Follow each person** as a lead, with a status, private notes and a timeline of everything that happened.
* **Stay in control** of personal data with WordPress's export and erase tools.

No account, no API key and no per-form setup. Activate it and every CF7 form on your site starts saving its entries. Your data stays on your own site.

### Why Save Contact Form 7 Submissions to the Database?

* **Email is not a backup.** Mail servers fail, SMTP gets misconfigured and spam filters hide real enquiries. A copy in your database is always there.
* **Files stay with the message.** Uploaded attachments are kept next to the entry they belong to, not buried in an inbox.
* **One shared inbox for your team.** Every administrator sees the same entries, with clear read and unread status, so no message is answered twice or missed.
* **Your data stays on your site.** Entries are stored in your own WordPress database and are never sent to another server. See External Services below for the two optional feedback forms.

### How It Works

1. Install and activate Contact Form 7 and CF7 Submissions.
2. Visitors fill in your forms exactly as before. Contact Form 7 keeps sending its emails as usual.
3. Each submission, including its uploaded files, is saved to your database.
4. Open **Submissions** in the admin menu to read, filter, reply to, download and delete entries, or open **Submissions → Leads** to follow up with each sender.

### Key Features

#### Store Contact Form 7 Entries

**Automatic Contact Form 7 Database Storage**
Every submission from every CF7 form is saved to dedicated database tables, even when Contact Form 7 fails to send the notification email. Spam that Contact Form 7 or its spam protection flags is not saved.

**Works With Every Field Type**
Text, email, phone, textarea, number, date, dropdown, checkbox, radio and file fields are all saved. Fields with several selected options, such as checkboxes and multi-select dropdowns, are saved as a comma-separated list.

**File Upload Storage and Secure Download**
Files uploaded through your forms are copied to a protected folder and linked to their submission. Fields that accept several files are supported, and files with the same name are renamed so nothing is overwritten. Each entry shows the file name, type and size, with a download link that only administrators can use.

#### Manage Submissions

**All Entries in Your Dashboard**
Find the **Submissions** menu in the admin sidebar, right below **Contact**. The list shows the submission ID, who sent it, the form, the page it came from and the date and time, with sortable columns and pagination.

**Submission Counts on the Contact Forms Screen**
The Contact Forms list gets a **Submissions** column that shows how many entries each form has received. Click the count to see only that form's entries.

**Filter Submissions**
Narrow the list with the **form**, **container page**, **user** and **status** (read or unread) dropdowns, or click a form, page or user name in the list to filter by it. Entries from visitors who were not logged in are grouped under **Guest Users**.

**Detailed Submission View**
Open an entry to see every field and value, the uploaded files, and its details: submission ID, form name, the page it was sent from, the user (or Guest), IP address and date and time. Use **Older Submission** and **Newer Submission** to move through entries without going back to the list.

**Read and Unread Status, With a Count in the Menu**
New entries are highlighted. Opening an entry marks it as read, and you can mark it unread again to come back to it. The **Submissions** menu shows how many unread entries are waiting, so a new message is noticed on any admin screen.

**Bulk Actions and Clean Deletion**
Mark many entries as read or unread, or delete them in one go. Deleting a submission also removes its stored data and attached files, after a confirmation prompt, so nothing is left behind on your server.

#### Reply to the Sender

**Reply From WordPress**
Answer a submitter from the entry screen or from their lead. CF7 Submissions finds the email addresses entered in the form and lets you pick the recipient, then write a subject and message and send it through WordPress. No copy and paste into an email client.

**Replies Use Your Form's Sender Settings**
Replies are sent from the name and address set in the form's **Mail** tab in Contact Form 7, and the recipient is listed by the sender's name. If the form has no usable sender, WordPress's default is used.

#### Leads: One Record Per Person

**Every Sender, Once**
Every submission that has an email address is added to **Submissions → Leads**: one lead per address, with name, phone and company filled in from the form. A second message from the same person updates their lead instead of creating a duplicate.

**Status, Notes and a Timeline**
Mark each lead **Needs reply**, **Replied**, **Closed** or **Spam**. Keep private notes (note, call, meeting or email) that you can edit and delete. A timeline shows every submission, reply and status change in order.

**Find and Act on Leads**
Search the list, filter it by form, change the status of many leads at once, block an address, or export the list as a CSV file that opens safely in Excel.

**Turn Existing Submissions Into Leads**
A one-time build creates leads from the submissions you have already saved. You choose what status they start with, it runs with a progress bar, and what your submissions contain is never changed or deleted.

**Choose the Email Field, Per Form**
In the Contact Form 7 form editor, the **Leads** tab lets you pick the field that holds the sender's address, or turn leads off for that form. By default the plugin finds it for you.

**Block an Address**
Block a lead's email address from one lead or in bulk. Replies from the plugin are refused for a blocked address.

#### Privacy and Control

**Privacy Tools**
Leads, notes and submissions are included in WordPress's **Export Personal Data** and **Erase Personal Data** tools. Erasing a person removes their lead and, unless you turn that off in **Submissions → Settings**, their submissions too. A submission that only mentions the address in someone else's entry is left alone.

**Keep Activity Only as Long as You Need**
Delete a lead's activity (status changes, replies, blocking) automatically after a number of days, in **Submissions → Settings → Privacy**. Notes, leads and submissions are never deleted by it, and it is off by default.

**Roles and Permissions**
Administrators can do everything. To give another role access, add the capabilities `cf7sub_view_leads`, `cf7sub_manage_leads`, `cf7sub_delete_leads`, `cf7sub_export_leads` or `cf7sub_manage_settings` to it.

**Lightweight and Secure**
Built only for Contact Form 7. Every admin action is checked with a nonce and limited to administrators (or to roles you give the plugin's capabilities). Uploaded files are kept in a folder that blocks direct access on Apache servers, and downloads go through a guarded handler. No scripts or styles are loaded on the pages that show your forms (the plugin only adds two hidden fields to each form), and it is translation ready.

#### For Developers

Hook into storage and the admin screens with `cf7sub_submission_stored` and `cf7sub_list_before`. Work with leads through `cf7sub_lead_created`, `cf7sub_lead_updated`, `cf7sub_lead_deleted`, `cf7sub_event_logged` and the filters `cf7sub_lead_field_map`, `cf7sub_lead_before_save`, `cf7sub_lead_statuses`, `cf7sub_leads_list_columns` and `cf7sub_leads_bulk_actions`. Override the list and single views by copying them to `<your-theme>/cf7-submissions/`. Return `true` from the `cf7-submissions_delete_data_on_uninstall` filter to remove all tables and files when the plugin is deleted.

### What Gets Saved With Each Submission

* All form field values
* Uploaded files, with their name, type and size
* The form that was used
* The page or post the form was submitted from
* The logged-in user, or Guest for visitors
* The visitor's IP address
* The date and time of the submission

For each sender who gave an email address, a lead is also kept: the address, name, phone, company, status, your notes and an activity timeline. Your own notes are stored on your site and nowhere else.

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

1. Install and activate [Contact Form 7](https://wordpress.org/plugins/contact-form-7/) if you have not already.
2. In **Plugins → Add New**, search for **CF7 Submissions**, then click **Install Now** and **Activate**. You can also upload the `cf7-submissions` folder to `/wp-content/plugins/` and activate it from the **Plugins** menu.
3. Open the new **Submissions** menu in the admin sidebar, right below **Contact**. Entries from your forms appear here as soon as they are sent.

== Frequently Asked Questions ==

= Where does Contact Form 7 save form submissions? =

By default it does not. Contact Form 7 sends each submission as an email and keeps no copy. CF7 Submissions saves a copy of every entry, and its uploaded files, in your WordPress database so you can read it later in **Submissions**.

= How do I save Contact Form 7 submissions to the database? =

Install and activate CF7 Submissions next to Contact Form 7. Every form on your site starts saving its entries straight away, with nothing to set up. Open **Submissions** in the admin menu to see them.

= How does it work? =

CF7 Submissions hooks into Contact Form 7 when a form is sent and writes the entry and its files to its own database tables. Your visitors and Contact Form 7's emails are not affected. In your dashboard you can read, filter, reply to, download and delete entries, and follow each sender as a lead.

= Is it an alternative to Flamingo or CFDB7? =

It does the same basic job, keeping Contact Form 7 entries in your database, and adds replies from WordPress, leads with notes and a timeline, and privacy tools. It does not import entries saved by other plugins yet, so older entries stay where they are.

= Is it a CRM? =

No. It keeps one record per sender with a status, private notes and a timeline, which is enough to follow up on enquiries. It does not send campaigns or manage deals.

= Does it work with other contact form plugins? =

Unfortunately, no. It's developed on top of and compatible with Contact Form 7 only.

= How can I contact the user? =

With CF7 Submissions, you have the option to reply to users directly from the submission view screen in the dashboard. It automatically picks up the email address(es) submitted in the form fields.

= Can I download the attachments submitted by the user? =

Yes. Open the submission and click the file to download it securely.

= What will happen to the files if I delete a submission? =

If you delete a submission, all input data along with the attachment files will be deleted.

= Do I need to set anything up for each form? =

No. Once activated, CF7 Submissions saves entries from all your Contact Form 7 forms automatically. The only optional setting per form is the **Leads** tab in the form editor, to choose which field holds the sender's email or to turn leads off for that form.

= Where can I find the saved submissions? =

Go to **Submissions** in your WordPress dashboard. You can also click the count in the **Submissions** column on the Contact Forms list to see the entries of a single form.

= Will it save submissions that were sent before I installed the plugin? =

No. Contact Form 7 does not keep a copy of past messages, so there is nothing to import. Every submission made after you activate the plugin is saved.

= Contact Form 7 is not sending emails. Will I still get the entries? =

Yes. Entries are saved whether the email is sent or fails, so messages that never leave your server, bounce, land in spam or get deleted from your inbox are all kept in your dashboard. You should still fix your mail setup, for example with an SMTP plugin, so you get notified of new entries.

= Are spam submissions saved? =

No. Submissions that Contact Form 7 or its spam protection (such as reCAPTCHA or Akismet) flags as spam are not saved.

= Does it change the emails Contact Form 7 sends? =

No. Contact Form 7 keeps sending its emails exactly as before. CF7 Submissions only saves a copy of each entry.

= Who can see the submissions? =

Only users who can manage site options, which by default means Administrators. The leads screens and settings can also be opened up to other roles by giving them the plugin's capabilities (see **Roles and Permissions**).

= Are uploaded files safe? =

Uploaded files are copied to `wp-content/uploads/cf7-submissions`, and the folder is protected with an `.htaccess` file so they cannot be opened by direct link on Apache servers. Administrators download them through a protected download link. If your site runs on Nginx, add a rule to deny direct access to that folder.

= What information is stored with each submission? =

All form field values, uploaded files, the form, the page it was submitted from, the user ID of a logged-in visitor, the visitor's IP address and the submission time. Since this can include personal data, mention it in your privacy policy.

= Can I export submissions to CSV or Excel? =

You can export the **Leads** list as a CSV file from **Submissions → Leads**. It contains the leads on screen (the status, form and search you have chosen) and opens safely in Excel. Submissions themselves cannot be exported yet. They can be viewed, filtered, replied to and deleted from the dashboard.

= What happens to my data if I uninstall the plugin? =

Your saved submissions and uploaded files are kept in the database and in the uploads folder, so you do not lose them by accident. To remove everything when the plugin is deleted, turn on **When the plugin is deleted** in **Submissions → Settings** (it is off by default), or let a developer return `true` from the `cf7-submissions_delete_data_on_uninstall` filter.

= What are leads, and do I have to use them? =

A lead is one person, identified by email address, with all their submissions, your notes and a timeline in one place. They are created automatically when a submission has an email address. You can turn leads off for a single form in its **Leads** tab. Your submissions list works exactly as before.

= Can I reply to a sender from WordPress? =

Yes. Use the **Contact Sender** box on a submission or on a lead. The email is sent from the name and address in the form's **Mail** tab, and a reply from a lead marks it **Replied**.

= What happens to a lead if I delete it? =

The lead, its notes and its timeline are deleted. The submissions it came from are kept, and a later message from the same address starts a new lead.

= Does it slow down my site? =

It adds a few database writes when a form is submitted. No scripts or styles are loaded on the front end; the only addition to a form is two hidden fields.

= Is CF7 Submissions free? =

Yes. All features listed on this page are free.

== Screenshots ==

1. Leads list with status filters, form filter, search and CSV export
2. Lead screen with the profile, status, email status and linked submissions
3. Reply to a lead from WordPress, add notes and calls, and follow the activity timeline
4. Submissions list with the lead each entry belongs to, unread highlighting and bulk actions
5. Single submission with form data, submission details and the reply box
6. Settings: choose which form field holds the sender's email, per form
7. Submissions count column on the Contact Forms list, linking to each form's entries

== Changelog ==

= v0.80 — 2026-12-03 =

NEW:

- **Leads.** Every submission with an email address is linked to a lead, one per person. The new Leads screen lists them with status filters (Needs reply, Replied, Closed, Spam), a form filter, search, sorting and CSV export
- **Lead screen** with an editable profile (name, phone, company, job title), the person's submissions, notes, calls and meetings, and an activity timeline
- **Reply from the lead screen.** Replies are sent from the form's own From address, logged on the timeline, and move the lead to Replied
- **Block an email address** so replies to it are refused. Unblock restores its earlier state
- **Build leads from existing submissions** from the Leads screen, with progress shown while it runs. Choose how old submissions start: all needing a reply, only recent ones, or all closed. Statuses are locked while it runs
- **Bulk actions** on Leads: change status, block or unblock an email, delete
- **Lead column on the Submissions list**, and the lead's name on a submission links to its screen
- **Submissions has its own top-level menu**, with Submissions, Leads and Settings
- **Settings** with General, Forms, Privacy and Tools tabs. Forms shows which field holds the sender's email for each form, with a link to change it in the form editor's new Leads tab
- **Privacy:** leads and their notes are covered by the WordPress personal-data exporter and eraser, and activity older than a chosen number of days can be deleted automatically. Notes, leads and submissions are never deleted by this
- **Roles:** new capabilities `cf7sub_view_leads`, `cf7sub_manage_leads`, `cf7sub_delete_leads`, `cf7sub_export_leads` and `cf7sub_manage_settings`. Administrators have them all with no role changes written to your database

FIXES:

- **Submission counts were blank on the Contact Forms list** with current WordPress
- **A forged user ID could be posted with a form.** The hidden user ID is now signed, and an unsigned value is saved as a guest
- **Replies were not always sent from the form's From address**, and the recipient was not named. A site title with square brackets no longer breaks it
- Reply recipients are limited to the email addresses the submission contains
- The reply form always shows the outcome, in green when sent and red when not, even when the server sends back something unexpected
- The database now has an index on the field and file tables, so deleting and opening a submission stays fast on large sites
- Leads screen stays fast on large sites: sorted pages past page 50 are loaded with a cursor instead of an offset

IMPROVEMENTS:

- The Leads list uses one index for sorting, with no full sort on a site with hundreds of thousands of leads
- The submission screen and the lead screen share one reply box
- Admin screens can be overridden from a theme, in `<theme>/cf7-submissions/leads/single.php` and the like

FOR DEVELOPERS:

- New filters: `cf7sub_lead_field_map`, `cf7sub_lead_before_save`, `cf7sub_leads_list_columns`, `cf7sub_leads_column_value`, `cf7sub_leads_bulk_actions`, `cf7sub_erase_submissions`
- New actions: `cf7sub_lead_created`, `cf7sub_lead_updated`, `cf7sub_lead_deleted`, `cf7sub_leads_bulk_action`, `cf7sub_event_logged`
- Helper functions `cf7sub_user_can()`, `cf7sub_sign_user_id()` and `cf7sub_verify_user_id()`
- Database version 1.4.0. The upgrade adds the lead tables and indexes on the next admin visit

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

= 0.80 =
Adds Leads and a database upgrade that runs on your next admin visit. Saved submissions and files are kept. Back up your site before updating.

= 0.50 =
Internal rewrite. Saved submissions and files are kept. Back up your site before updating. Developers: the `cf7sub_get_posts` filter was renamed `cf7-submissions_get_posts`.

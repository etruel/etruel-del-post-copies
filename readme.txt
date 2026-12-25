=== WP Delete Post Copies ===
Contributors: etruel, khaztiel, gerarjos14, vanbom  
Donate link: https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=VTNR4BH8XPDR6  
Tags: posts, duplicates, delete, duplicated posts, remove copies  
Requires at least: 6.2  
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 7.0.0
License: GPLv2 or later  
License URI: http://www.gnu.org/licenses/gpl-2.0.html  

Delete duplicate posts by title or content, including attachments, with powerful filters. Supports manual and scheduled cleanups.

== Description ==

**WP Delete Post Copies** is a powerful tool to search and delete duplicate posts by comparing their titles or content. You can filter results by category or post status, choose which post to keep, and remove the rest — including their media files.

You can run deletions manually with previews or set up scheduled cleanups using WordPress cron jobs. This plugin also offers the unique feature of deleting locally hosted images from post content (`<img>` tags), in addition to attached media.

Maker of Campaigns of deletes. With every campaign can search and delete duplicated posts (types) by title or content on different categories and can permanently delete them with images or send them to the trash in manual mode or automatic squeduled with Wordpress cron.

> ⚠️ **Please backup your database and files before running deletions.**

=== Key Features ===

* Detects duplicates by **title**, **content**, or both, optionally ignoring capitalization and extra spaces.
* Finds duplicates on large sites: the database returns only the repeated posts, whatever the size of the site.
* **Review before removing:** every manual clean-up shows the duplicate groups first. You choose which copy stays in each group and can skip any copy.
* Choose which copy is kept: the oldest, the newest, the most recently edited, the one with most comments or the one with a featured image.
* **Move to Trash by default.** Deleting permanently is a separate option and asks you to type the number of posts to confirm.
* Clean-ups run in small batches with a progress bar and a **Stop** button, so the server never times out.
* **History** of every run: which posts were removed, which post was kept instead, **Restore** while they are in the Trash, and a CSV report.
* Optional **schedule**: every day, every week, every few hours or a custom cron expression.
* Filter by **post types**, **post status** and **categories**. Internal post types are hidden unless you ask for them.
* Protect posts that no rule may touch.
* Attached files and images in the content are only deleted with "Delete permanently", only inside the uploads folder and only if no other post uses them.

== Why use WP Delete Post Copies? ==

Cleaning up duplicate content is essential for:

✅ **Improving SEO** — Avoid penalties from search engines due to repeated content.  
✅ **Optimizing database performance** — Fewer posts = faster queries.  
✅ **Reducing storage usage** — Delete media files tied to duplicates and save space.  
✅ **Maintaining editorial quality** — Keep your content clear and consistent.  
✅ **Saving time** — Automate cleanups and avoid tedious manual checks.

== Large sites ==

Manual clean-ups work in batches of 10 posts per request, so they are not interrupted by server timeouts. Scheduled runs remove up to "copies per run" posts each time (100 by default); lower that value on slow servers.

**PLEASE MAKE BACKUPs OF YOUR DATABASE AND FILES BEFORE USE.**
This will avoid you many problems if something goes wrong.

== Add-On ==  
🔌 **[WP Delete Post Copies PRO](https://etruel.com/downloads/etruel-del-post-copies-pro/)**
Take your site cleanup to the next level.  
With **WP Delete Post Copies PRO**, you can not only remove duplicates — you can also schedule campaigns to automatically delete old posts based on a selected date.

Perfect for:  
✅ Implementing content retention policies (e.g., automatically delete posts older than 6 months).  
✅ Keeping your database lean and optimized continuously.  
✅ Improving SEO by removing outdated content.  
✅ Saving server space by deleting old media linked to posts.

**Additional PRO Features:**  
- Scheduled campaigns to delete old posts by selected date.  
- More filters and advanced configuration options.  
- Better performance on large sites with big databases.  
- Priority support and ongoing updates.

> 📢 Many users already trust our tools to keep their sites fast and free of duplicate content!  
**[Click here to learn more about WP Delete Post Copies PRO](https://etruel.com/downloads/etruel-del-post-copies-pro/)**


**DISCLAIMER:**
This plugin is designed to permanently delete posts, images, and other data. Use it with extreme caution.
The use of this plugin and its extensions is entirely at your own risk. We will not be held responsible for any issues arising from its use, including but not limited to: difficulties in operation, inaccuracies or incomplete results, data loss, compatibility problems, computer viruses, malicious code, or any other technical problems.
We are not liable for any direct, indirect, incidental, special, consequential, or punitive damages (including but not limited to lost profits, lost data, costs of replacement services, or missed business opportunities) resulting from the use of this plugin or any related tools, services, or linked resources — regardless of the cause or legal theory, even if we have been advised of the possibility of such damages.

== Installation ==
You can either install it automatically from the WordPress admin, or do it manually:

1. Upload the plugin to `/wp-content/plugins/` and unzip it.
2. Activate it from the **Plugins** menu in WordPress.
3. Go to **Duplicate Posts** in the admin menu and run a quick scan, or create a rule.

== Screenshots ==
1. Rules list: schedule switch, what each rule compares and the result of its last run.
2. Step 1 of a rule: where to look and what counts as a duplicate.
3. Step 2: review the duplicate groups. The kept copy is marked in green.
4. Step 3: Move to Trash (recommended) or delete permanently.
5. Deleting permanently asks you to type the number of posts.
6. Done: summary, View Trash, CSV report and History.

== Changelog ==

= 7.0.0 =

* **New interface:** a "Duplicate Posts" menu with Rules (the new name of Campaigns), a rule editor in 3 steps (What to compare, Review, Clean up), a History page and a simpler Settings page.
* **Review before removing:** manual clean-ups show the duplicate groups first and only remove the posts you saw.
* **Made for very large sites:** the whole site is searched in a single database read that brings back only the posts of that run. Searches and runs have a time limit, and what is left waits for the next run.
* **The posts-per-run limit counts copies**, up to 1,000 per run, so every run moves forward.
* **Choose which copy stays:** oldest, newest, most recently edited, most comments or with a featured image. Option to ignore capitalization and extra spaces, in any language.
* **Move to Trash for every post type**, products and custom types included, and it is the default. Files are only deleted with permanent deletion, which asks for confirmation.
* **Shared images stay:** a file is kept while another post uses it as featured image, in its content, in a gallery, in a product gallery, in a custom field or in a page builder. The site logo, the site icon and category images are kept too.
* **Thousands of files checked at once:** the whole site is read a single time per clean-up to know which files are in use. On very large sites the reading goes on in the next turn from where it was.
* **Progress and Stop** in manual clean-ups, a **history** of the posts each run removed, saved while the run advances, with **Restore** and a **CSV report**. The list of each run loads when you open it, so the history stays light.
* **Simple schedule:** at regular intervals (5 minutes to 12 hours), on chosen days of the week at up to 4 times, or once a month, with the next 3 runs on screen. Cron expressions stay available as an advanced option. New rules run automatically only when you turn it on.
* **You decide when automatic clean-ups start again:** after updating from 6.x, scheduled rules wait paused. A notice links to each one, so you can review what it would remove and turn them all on with one click.
* **Always protected:** the front page, the posts page, the privacy policy page and every post you choose, checked again right before each post is removed.
* **Stronger security:** every action checks the user and the request, and file deletion stays inside the uploads folder.
* **Updates in order:** the PRO add-on waits until this plugin is up to date, and its row says so.
* **In your language:** every screen, the help included, in 17 languages: Arabic, Chinese, Dutch, French, German, Greek, Italian, Japanese, Persian, Polish, Portuguese (Brazil), Romanian, Russian, Slovak, Spanish (12 countries), Turkish and Vietnamese.
* Compatible with WordPress 7.2. Requires WordPress 6.2 and PHP 7.4 or later.

= 6.0.4 Mar 24, 2026 =

* **Full compatibility with PHP 8.2 and 8.3:** Eliminates all warnings and notices related to dynamic properties that were flooding the error logs. Your site will be cleaner and faster.
* **Support for WordPress 6.9+:** Fixed a script dependency error that was causing notices in the admin panel. Works perfectly with the latest versions of WordPress.
* **Greater stability:** Optimized the loading of Select2 scripts to avoid conflicts with other plugins and themes.
* **Enhanced security:** Updated the minimum requirement to PHP 7.0+ to ensure compatibility with modern, secure environments.

= 6.0.3 Nov 11, 2025 =
* Improvements to the CSS styles used for tabs on screens.
* Fixes a bug with cron on certain campaigns.
* Fixes Vulnerabilities in the settings page. Thanks to WordFence!

= 6.0.2 May 19, 2025 =
* Refreshed the Settings screen to better highlight the PRO features and license field — now cleaner and easier to use.
* Added improved version compatibility checks to prevent any mismatch between the free and PRO versions.
* Fixed an issue where the MIN/MAX Post ID filters weren’t working as expected in the last update.
* Improved post date comparison logic in queries for more accurate detection and cleanup.

= 6.0.1 Apr 28, 2025 =
* Rebranded the "WP Delete Oldest Post" addon to **[WP Delete Post Copies PRO](https://etruel.com/downloads/etruel-del-post-copies-pro/)**.
* Introduced internal **version control** for better upgrade handling and future compatibility.
* Improved plugin structure and internal architecture for better performance and maintainability.
* General code cleanup and optimization across all modules.
* Enhanced compatibility with latest WordPress versions and plugins.
* Bump to WP 6.8

= 6.0 Mar 29, 2025 =
* Major version. Important release & must update version.
* **First use should be in a test environment.**
* Fixes Vulnerabilities report.
* Many security improvements.
* Nonce added on erase logs actions.
* Refactored all Ajax avoiding use of WP_Ajax_Response objects.
* Refactored all raw SQL queries to use WordPress standard query functions for improved compatibility and security.
* Many bug fixes.
* Bump to WP 6.7.2

= 5.5 Mar 20, 2023 =
* Bug fix for compatibility in php 8.
* Bump to WP 6.2.0

= 5.4 Oct 7, 2021 =
* Lot of tweaks for PHP notices and warnings.
* Added Select2 js and css files in local directory.
* Added pot catalog and Spanish translation files.
* Updated icons and banners. :D
* Removed calls to external files.
* Improved security.
* Bump to WP 5.8.1

= 5.3.2 May 3, 2021 =
* Fixes wrong behaviors of Exclude Posts (types) by ID option.

= 5.3.1 Apr 29, 2021 =
* Bump to WP 5.7.1
* Many tweaks on CSS styles.

= 5.3 Apr 19, 2021 =
* Fixes some queries according with the selected options.
* Allows search duplicates by title AND content or one of both.
* Added many JS conditions to avoid wrong behaviors on running campaigns.
* Initially disabled GO button before save a campaign.
* Added Select2 field to allow select excluded post(types) by name.
* Fixed some behaviors on run all campaigns. 
* We've welcomed a new contributor to the etruel/netmdp team: @vanbom started helping us with development ;-D
* Updated plugin URI and author URI.
* Updated License library to support auto-updates.

= 5.2 Feb 20, 2019 =
* Tested to work with WordPress 5.1
* Updates Plugin updater class.
* Some tweaks in the license handler.

= 5.1 =
* Fixed issue of the "Ignore Categories" option.

= 5.0 =
* All code was improved from scratch.
* Added the functionality of deletion of posts by campaigns.
> This allows different filters for campaigns or even use the complement of deletion of old posts in a campaign and in other continue looking for duplicates.
* The results and logs are in tabs inside each campaign editing.
* Fixed the issues reported with the cron malfunctions.

= 4.0.2 =
* Fixed "Warning: Cannot modify header information - headers already sent" that breaks login in some cases.
* Fixed issue deleting a single post in manual mode by table link.
* Updated Screenshots

= 4.0.1 =
* Tested Up to WP 4.2.2
* Fixed the site crash issue reported by asisrodriguez. Thanks!
* Better Readme file. (this :)
* New icons.

= 4.0 =
* Added options to search duplicates by post types.
* Category option only works with posts. (ToDo custom tax for post types)
* Added options to search duplicates by post status.
* Added option to delete images attached to a post.
* Added option to search and delete images in content before delete a post.
* Better style on table showing posts to delete.
* Added option to delete a single post by click.
* Fixed scheduled cron jobs.
* Almost all plugin recoded to make it pluggable to add-ons and Wordpress better practices.

= 3.10 =
* Added options to search duplicates for title or content. 
* Added scrolled log to bottom of page. 

= 3.02 =
* some fixes in main query. 

= 3.01 =
* Added Option for show posts that will be deleted.
* Added Option for Ignore Categories.
* Optimized querys in both cases, with and without categories.

= 3.0Beta =
* Added Categories Option for check duplicated only in selected categories.
* Fixed scheduled feature that work diferent in newers versions of WP.
* Thanks to "Neso" for his production. ;)

= 2.0 =
* Added scheduled feature, icons, and cleaned some codes.
* First public release.

= 1.0 =
* Initial plugin. Private. Based in others plugins like Deleted duplicated post and so on..
Just click for delete.	

== Upgrade Notice ==
7.0.0 New interface and searches made for very large sites. Scheduled rules wait paused after updating: review them and turn them on from the notice. With the PRO add-on, update this plugin first and then PRO to 4.0.
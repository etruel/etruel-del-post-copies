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

Find duplicate posts by title or content, review them and remove the extra copies. With Trash, history, restore and automatic clean-ups.

== Description ==

**WP Delete Post Copies** finds the posts that are repeated on your site and removes the extra copies. You see every group of duplicates first, choose which copy stays, and the rest go to the Trash.

It works with posts, pages, products and any other post type, on small blogs and on very large sites.

= Clean up in 3 steps =

1. **What to compare:** same title, same content or both, and where to look: post types, statuses and categories.
2. **Review:** the duplicate groups, with the copy that stays marked in green. Keep another one, or skip any post.
3. **Clean up:** move the copies to the Trash or delete them permanently.

Save it as a **rule** and run it whenever you want, or let it run by itself. Just installed? **Quick scan** looks for published posts with the same title in one click.

= You are always in control =

* **Review before removing:** a manual clean-up removes only the posts you saw and selected.
* **Move to Trash by default.** Deleting permanently is a separate option, and it asks you to type the number of posts to confirm.
* **History and Restore:** which posts each run removed, which one was kept, a button to bring them back while they are in the Trash, and a CSV report.
* **Protected posts:** choose the posts no rule may touch. The front page, the posts page, the privacy policy page and the WooCommerce pages are always protected.
* **You choose which copy stays:** the oldest, the newest, the most recently edited, the one with most comments or the one with a featured image.

= Images and files, handled with care =

With "Delete permanently" you can also remove the files attached to the copies and the images inside their content. A file is kept while anything else uses it: another post, a gallery, a product, a custom field, a page builder, a category, the logo or the site icon.

= Automatic clean-ups =

Turn on the schedule of a rule and choose when it runs: every few minutes or hours, on some days of the week at up to 4 times, or once a month. The next 3 runs are always on screen. Cron expressions are there for advanced users.

= Made for very large sites =

* The database does the search and returns only the posts of that run.
* Manual clean-ups work in small batches, with a progress bar and a **Stop** button.
* Searches and automatic runs have a time limit, and what is left waits for the next run.

= In your language =

Every screen and the help tabs come in 17 languages: Arabic, Chinese, Dutch, French, German, Greek, Italian, Japanese, Persian, Polish, Portuguese (Brazil), Romanian, Russian, Slovak, Spanish (12 countries), Turkish and Vietnamese.

= Why clean up duplicate posts? =

* **SEO:** search engines find one page for each story instead of several.
* **Order:** readers and editors find what they look for.
* **Space:** fewer posts in the database and fewer files on the server.
* **Time:** a rule does in seconds what takes hours by hand.

It goes very well with sites that import content from feeds, where the same story often arrives more than once.

> **Please back up your database and files before deleting posts permanently.**

= WP Delete Post Copies PRO =

**[WP Delete Post Copies PRO](https://etruel.com/downloads/etruel-del-post-copies-pro/)** adds a second type of rule: **Old posts**.

* Remove the posts older than a period, for example 6 months. The limit moves forward every day, so the site keeps only the most recent ones.
* Or everything before a fixed date.
* By the day the post was published or the day it was last edited.
* With the same review, history, restore, protected posts and schedule.

Perfect for news, events, offers and any content that expires.

= Disclaimer =

This plugin is designed to permanently delete posts, images, and other data. Use it with extreme caution.
The use of this plugin and its extensions is entirely at your own risk. We will not be held responsible for any issues arising from its use, including but not limited to: difficulties in operation, inaccuracies or incomplete results, data loss, compatibility problems, computer viruses, malicious code, or any other technical problems.
We are not liable for any direct, indirect, incidental, special, consequential, or punitive damages (including but not limited to lost profits, lost data, costs of replacement services, or missed business opportunities) resulting from the use of this plugin or any related tools, services, or linked resources — regardless of the cause or legal theory, even if we have been advised of the possibility of such damages.

== Installation ==
You can either install it automatically from the WordPress admin, or do it manually:

1. Upload the plugin to `/wp-content/plugins/` and unzip it.
2. Activate it from the **Plugins** menu in WordPress.
3. Go to **Duplicate Posts** in the admin menu and run a quick scan or create a rule.

== Frequently Asked Questions ==

= Can I get back a post that was removed? =

Yes, if the rule moves the copies to the Trash, which is the default. Open **Duplicate Posts > History**, find the post and click "Restore". Posts deleted permanently cannot be restored.

= Will the plugin remove anything by itself? =

Only if you turn on the schedule of a rule. New rules run when you start them.

= I am updating from version 6. What happens to my campaigns? =

They are now called rules and keep their settings. The scheduled ones wait paused, because the search now covers the whole site: a notice links to each one so you can review it and turn it on again.

= How many posts does an automatic run remove? =

Up to the "copies per run" of the rule: 100 by default and up to 1,000. The rest waits for the next run.

= What happens to the images of the copies? =

Nothing, unless you choose to delete them, which is only possible with "Delete permanently". Files that something else on the site uses are kept.

= Does it work with WooCommerce products and custom post types? =

Yes. Choose the post types in "Where to look".

== Screenshots ==
1. Rules list: schedule switch, what each rule compares and the result of its last run.
2. Step 1 of a rule: where to look and what counts as a duplicate.
3. Step 2: review the duplicate groups. The kept copy is marked in green.
4. Step 3: Move to Trash (recommended) or delete permanently.
5. Deleting permanently asks you to type the number of posts.
6. Done: summary, View Trash, CSV report and History.

== Changelog ==

= 7.0.0 Dec 28, 2026 =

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
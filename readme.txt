=== WP Database Backup - Unlimited Database & Files Backup by Backup for WP ===
Contributors: databasebackup
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Tags: Database backup, backup, cloud backup, files backup, wordpress backup.
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 5.6.20
Stable tag: 7.18

Create & Restore Database Backup easily on single click. Manual or automated backups (backup to Dropbox, Google drive, Amazon s3,FTP,Email).

== Description ==

WP Database Backup plugin helps you to create Database Backup and Restore Database Backup easily on single click. Manual or Automated Database Backups And also store database backup on safe place- Dropbox,FTP,Email,Google drive, Amazon S3

== Features ==
<ul>
<li>Create Database Backup
WP Database Backup plugin helps you to create Database Backup easily on single click.</li>

<li>Auto Backup - Backup automatically on a repeating <strong>schedule</strong></li>
<li>Website Migration - Migration Your Site with Just One Click!</li>

<li>Download backup file direct from your WordPress dashboard</li>

<li>Easy To Install(Very easy to use)
WP Database Backup is super easy to install. </li>

<li>Simple to configure(very less configuration), less than a minute.</li>

<li>Restore Database Backup
WP Database Backup plugin helps you to Restore Database Backup easily on single click.</li>
<li>Multiple storage destinations</li>
<li>Store database backup on safe place- <strong> Dropbox, Google drive, Amazon s3, FTP, sFTP, Backblaze, Email</strong></li>
<li>Reporting- Sends emailed backups and backup reports to any email addresses</li>
<li><strong>Exclude Table</strong></li>
<li>Database backup list pagination</li>
<li>Search and Replace in database backup file.</li>
<li>Search backup from list(Date/ Database Size)</li>
<li>Sort backup list (Date/ Database Size)</li>
<li>Save database backup file in zip format on local server And Send database backup file to destination in zip format</li>
<li>Documentation</li>
</ul>

== Subscribe to Backup for WP Cloudstorage ==
<ul>
<li>We are excited to introduce a new feature for the Backup for WP plugin , our <a target="_blank" href="https://backupforwp.com/register">Backup For WP Cloudstorage</a>. </li>
<li><strong>Affordable Pricing</strong>: Only $1 per 50GB of storage per website per month, with a flexible pay-as-you-go model. </li>
<li><strong>14-Day Free Trial</strong>: Start with a 14-day free trial to experience the benefits of cloud storage without any upfront cost.  </li>
<li><strong>Scalable Storage</strong>: Easily adjusts to your storage needs, providing as much space as required for your backups. </li>
<li><strong>Secure Cloud Storage</strong>: All backups are stored securely in the cloud, protecting your data from unauthorized access </li>

</ul>

== Support ==

We try our best to provide support on WordPress.org forums. However, We have a special [team support](https://magazine3.company/contact/) where you can ask us questions and get help. Delivering a good user experience means a lot to us and so we try our best to reply each and every question that gets asked.

== Bug Reports ==

Bug reports for WP Database Backup  are [welcomed on GitHub](https://github.com/ahmedkaludi/wp-database-backup). Please note GitHub is not a support forum, and issues that aren't properly qualified as bugs will be closed.


== Installation ==
1. Download the plugin file, unzip and place it in your wp-content/plugins/ folder. You can alternatively upload it via the WordPress plugin backend.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. WP Database Backup menu will appear in Dashboard->Backups. Click on it & get started to use.

[youtube https://www.youtube.com/watch?v=st8L90lTDwU]

== Screenshots ==

1. Database and full backup history with options to download, restore, or remove backups.
2. Auto scheduler settings with options to enable automatic backups and set database or full backup frequency.
3. Configure options for FTP, local backup, and email, with Google Drive, Amazon S3, and Dropbox.
4. Backup for WP plugin settings screen showing backup and log configuration options.

== Changelog ==
= 7.18 =
* 18-12-2026
* Fix: Multisite sub-site Administrators could download and restore the entire network database. Backup, download, restore, and delete now require a Super Admin.
* Fix: PHP SQL dumps wrote WordPress's % placeholder into the file, so a later restore stored each percent 65 bytes longer and corrupted serialized values.

= 7.17 =
* 05-12-2026
* Fix: Incorrect Authorization to Authenticated (Administrator+) via AJAX Actions disclosed by Wordfence (Sawyer)
* Fix: Unauthenticated Second-Order SQL Injection via WooCommerce Guest Checkout when using Encrypted data restore disclosed by Wordfence (Bonnie Hines)

= 7.16 =
* 24-11-2026
* New: BFCM 2026 promo banner
* Improvement: Feedback form improvements

= 7.15 =
* 12-11-2026
* Fix: Direct access to the backup folder is denied on Apache and IIS.
* Fix: The FTP debug log is no longer written into backup folder.

= 7.14 =
* 10-11-2026
* Improvement: Improved FTP uploads and local backup cleanup #149
* Improvement: PCP improvements #152

= 7.13 =
* 24-08-2026
* Fix: Authenticated arbitrary file upload disclosed by Wordfence
* Test: Test with WordPress 7.1 and update readme.txt

= 7.12 =
* 16-06-2026
* Fix: Authenticated (Administrator+) OS Command Injection via 'wp_db_exclude_table' Parameter disclosed by Irwan Kusuma ( Wordfence )

= 7.11 =
* 19-05-2026
* Improvement: Improved code according to latest PCP guildelines #144
* Test: Tested for Wordpress 7.0 #143

= 7.10 =
* 17-03-2026
* Fix: Backup list shows wrong or duplicated destinations #138
* Fix: Fatal error - Call to a member function db_connect() on null on restoring backup #140
* Improvement: Improvement in tabs #139

= 7.9 =
* 22-01-2026
* Fix: Conflict issue with PHP 5.6 version. #129
* Fix: 0 bytes showing in the website list #122
* Test: Proper Testing of cloud backup #119

= 7.8 =
* 15-12-2025
* New: Support for Generic S3 API connections #48
* Improvement: Make includes absolute/relative #111
* Improvement: Performance improvements #131
* Fix: Setting 'Local Backup Path' has no effect #132
* Test: Tested upto Wordpress 6.9

= 7.7 =
* 24-07-2025
* Fix: Receiving Backup Completion Emails Despite Email Notifications Not Being Configured #118
* Fix: Notification e-mails - URL of website is not clickable #124
* Fix: Notification e-mails - Website information is formatted with escaped HTML tags #125
* Fix: Log files are not created #128
* Improvement: Performance improvements #131
* Compatibility: PHP warning in PHP 8+ #130

= 7.6 =
* 09-05-2025
* Test: Tested upto WP 6.8
* New: Added Premium Plugin option

= 7.5 =
* 18-03-2025
* New: Feature of Website Migration

= 7.4 =
* 17-12-2024
* Improvement: Improve UX #97
* Improvement: Modify the UI of the "Access your Data" button under the Cloud Backup section #105
* Improvement: Change tag on wordpress plugin page #107
* Improvement: Code Improvement Part 3 #108
* Security Fix: Unauthenticated BackUp Exposure disclosed by Noah Stead (TurtleBurg)
* Test: Tested upto WP 6.7

= 7.3 =
* 26-09-2024
* Improvement: DB Incremental Backup improvements.
* Fix: Promo Notification dismiss issue #103

= 7.2 =
* 20-09-2024
* Fix: Backup stuck on DB Backed up when using Incremental backup.
* Improvement: Added resume capability to  DB backup for Incremental backup.

= 7.1 =
* 09-09-2024
* Fix: Timeout and Write Failures Due to Large Database #96
* Improvement: Incremental backup for Backblaze #85

= 7.0.1 =
* 28-08-2024
* Fix: Backup not starting after update 7.0

= 7.0 =
* 27-08-2024
* New: Data Anonymization 
* New: Backup time and scheduling 
* New: BackupforWP Cloud Storage Service
* New: Incremental backup for Backblaze

= 6.12.1 =
* 27-07-2024
* Fixed: Fatal error on PHP 7.2 and below after updating to version 6.12 #89

= 6.12 =
* 24-07-2024
* Improvement: Code & Performance Improvement according to Plugin check #90
* Compatibility: Tested with WordPress version 6.6
* Fixed: Multiple backups are getting created #89

= 6.11 =
* 13-06-2024
* Improvement: Added support for backblaze. #85

= 6.10 =
* 24-05-2024
* Improvement: Unable to translate the language using Loco Traslate #31

= 6.9 =
* 08-04-2024
* Improvement: Make an option to delete all plugin data on uninstall #77
* Improvement: Wrong polish encoding #83
* Compatibility : Tested with Wordpress  6.5 #82

= 6.8 =
* 17-02-2024
* Fixed: Setting in the email notification is not being saved. #78
* Improvement: PHP version compatibility and other readme changes #76

= 6.7 =
* 07-12-2023
* Added: Option to delete all the Backup lists at once #70
* Added: Support for database backup using SFTP #64
* Fixed: 1-click unsubscribe for email notification #24
* Compatibility: Tested with WordPress 6.4 #72
* Fixed: Auto Backup is not working for DropBox #58
* Fixed: Plugin is not being deactivated in multisite #74
* Improvement: readme txt improvements #22 #28

Full changelog available [ at changelog.txt](https://plugins.svn.wordpress.org/wp-database-backup/trunk/changelog.txt)

== Frequently Asked Questions ==

 = How to  create database Backup? =
 Follow the steps listed below to Create Database Backup

 <br>Create Backup:
  <br>1) Click on Create New Database Backup
  <br>2) Download Database Backup file.

= How to restore database backup? =
  Restore Backup:
  <br>Click on Restore Database Backup
  <br>OR
  <br>1)Login to phpMyAdmin
  <br>2)Click Databases and select the database that you will be importing your data into.
  <br>3)Across the top of the screen will be a row of tabs. Click the Import tab.
  <br>4)On the next screen will be a location of text file box, and next to that a button named Browse.
  <br>5)Click Browse. Locate the backup file stored on your computer.
  <br>6)Click the Go button

 = Always get an empty (0 bits) backup file? =
 This is generally caused by an access denied problem.
 <br>You don't have permission to write in the wp-content/uploads.
 <br>Please check if you have the read write permission on the folder.

= On Click Create New Database Backup it goes to blank page =
if the site is very large, it takes time to create the database backup. And if the server execution time is set to low value, you get go to blank page.
There may be chance your server max execution time is 30 second. Please check debug log file.
You will need to ask your hosting services to increase the execution time and the plugin will work fine for large data.
You can also try to increase execution time. Please make below changes – Add below line

php.ini

max_execution_time = 180 ;

Also Please make sure that you have write permission to Backup folder and also check your log file.

 = Want more features? =
 If you want more features then please contact us at 


== Upgrade Notice ==
* Sanitised multiple inputs and escape output to remove further risk of cross site script security.

== Credits ==

This plugin uses the following third-party libraries:

1. <strong> Google APIs Client Library for PHP </strong>
   - Author: Google
   - URL: https://github.com/googleapis/google-api-php-client
   - License: Apache License, Version 2.0 (the "License")
   - License URL: http://www.apache.org/licenses/LICENSE-2.0

2. <strong> PHP Secure Communications Library </strong>
   - Author: phpseclib
   - URL:https://github.com/phpseclib/phpseclib
   - License: MIT License (or any other applicable license)
   - License URL: http://opensource.org/licenses/MIT

3. <strong>PhpConcept Library - Zip Module </strong>
   - Author: Vincent Blavet
   - URL:http://www.phpconcept.net
   - License: License GNU/LGPL

4.  <strong>phpFileTree </strong>
   - Author: Cory S.N. LaViska's
   - URL: https://www.abeautifulsite.net/blog/2007/06/php-file-tree/

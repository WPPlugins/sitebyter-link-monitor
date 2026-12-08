=== SiteByter Link Monitor ===
Contributors: mnydish
Tags: broken links, link checker, 404, redirects, seo
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find broken links, missing images, redirect chains and 404 errors, see which pages are affected, and fix them.

== Description ==

SiteByter Link Monitor scans the links and images in your published content and menus, checks each one, and shows what is broken and exactly which pages it appears on. Nothing on your site is changed unless you choose to change it.

It also reads links stored in shortcode attributes and block data, so it works with page builders such as Enfold, not only plain post content.

**What it finds**

* Broken links: 404 and 410 responses, other 4xx errors, DNS failures, SSL and connection errors, redirect loops
* Missing images
* Redirect chains (two or more hops) and single redirects that should point straight to the final address
* Server errors (5xx) and timeouts
* Links that block automated checks (401, 403, 429 and similar), listed separately so they are not mistaken for broken links

Every problem shows the status code, the final address it leads to, the link text, a plain-language hint about what to do, and every page, post or menu where it appears. Each link can be rechecked or ignored.

**Free**

* On-demand scans from the dashboard
* Overview, Links tab with filters, search and bulk recheck/ignore, Pages tab, settings, dashboard widget
* Choose content types, include or skip external links and menus, set a timeout, exclude domains

**Pro** (separate download, from sitebyter.com)

* Scheduled monitoring (daily, weekly or every 30 days)
* Email alerts when new broken links appear
* Bulk fixes with undo: replace an address everywhere, update redirects to their final address, remove a link and keep its text, remove a broken image
* Reports: problem trend, printable branded client report (save as PDF) and CSV export

**Please note:** some websites refuse automated requests, so a link marked "Blocked" may work fine in a browser. Open it yourself before changing it.

== Installation ==

1. Upload the plugin and activate it.
2. Open Link Monitor in the admin menu and press Scan.

== Frequently Asked Questions ==

= Does it send my site data anywhere? =

No. Links are checked directly from your server. Nothing is sent to SiteByter or any third party, other than the requests to the link addresses themselves.

= Can it fix the problems? =

The free version shows you where each problem is so you can fix it. Pro adds bulk fixes with undo.

= Why is a link marked Blocked? =

The other site answered with an access, rate-limit or bot-protection response (401, 403, 429). These are not counted as broken. Check them in a browser.

= Why are some links marked Timed out? =

The other site did not answer within the timeout set on the Settings tab. Slow or overloaded sites are often fine on a second check; use Recheck.

= Will it slow down my site? =

Scans run in small steps from the dashboard, only while the scan page is open (free), and do not affect front-end visitors.

= Which links does it skip? =

mailto, tel, javascript and anchor links, plus common non-page addresses such as XML namespaces, and any domains you add to the exclude list. Social networks that block automated checks are excluded by default.

== Screenshots ==

1. Overview with problem counts and the pages that need attention first.
2. Links list with status, code, final address, filters and bulk actions.
3. Pages tab showing which pages contain problems.
4. Settings: content types, external links, menus, timeout and excluded domains.

== Changelog ==

= 1.0.0 =
* First release.

=== SearchLift ===
Contributors: dudelemon
Tags: seo, ai seo, llms.txt, schema, analytics
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your site to SearchLift, so the SEO titles, meta descriptions, schema, robots.txt and llms.txt it writes go live on your site.

== Description ==

[SearchLift](https://trysearchlift.com) audits your website, tracks the visitors that ChatGPT, Claude, Perplexity, Gemini and Google send you, checks what AI assistants say about your business, and writes the changes that help you get found. This plugin connects your WordPress site to your SearchLift account, so those changes are applied here for you instead of copied in by hand.

Once connected, SearchLift can:

* Set the SEO title and meta description of any page or post. With Yoast SEO, Rank Math, SEOPress, All in One SEO or Jetpack SEO active, the change goes through that plugin. Without one, SearchLift sets them itself.
* Add schema (JSON-LD structured data) to the head of a page.
* Publish articles to your blog.
* Publish your robots.txt and llms.txt.
* Install SearchLift's visitor tracking on your pages.

That is all it can do. SearchLift works only through this plugin's own endpoints, never through WordPress's own REST API, so it cannot sign in, see or manage users, install or change plugins or themes, or change any other setting. Each change is also checked against the permissions of the administrator who connected the site: page and post changes need the right to edit them, articles need the right to write posts (and to publish them, when they go live), and robots.txt, llms.txt and the tracking script need an administrator.

Every change can be reviewed and undone from SearchLift. Disconnecting stops SearchLift from changing anything; what it already changed stays in place. Deleting the plugin removes everything it stored.

You need a SearchLift account. There is a free plan.

== Installation ==

1. Install and activate the plugin.
2. Go to Settings > SearchLift and click Connect to SearchLift.
3. Sign in to SearchLift (or create a free account) and confirm the connection.

== Frequently Asked Questions ==

= Does SearchLift get my WordPress password? =

No. Connecting creates a key that only this plugin and your SearchLift account hold. SearchLift uses it to sign each request, and the plugin checks the signature before anything is read or changed. Each signed request works only once and only for five minutes, so a copied request cannot be sent again or changed.

= Can SearchLift administer my site? =

No. It can only make the changes listed above, through this plugin's own endpoints. If the person who connected the site loses the permission a change needs, SearchLift can no longer make that change.

= Which SEO plugins does it work with? =

Yoast SEO, Rank Math, SEOPress, All in One SEO and Jetpack's SEO tools. It also works with no SEO plugin at all.

= I have a robots.txt or llms.txt file in my WordPress folder. =

A real file is sent by your web server before WordPress runs, so it takes priority. Delete it if you want SearchLift to manage that file. Settings > SearchLift shows when this is the case.

= My site is set to discourage search engines. =

Then WordPress's own robots.txt, which keeps search engines out, stays in place until you change Settings > Reading.

== External services ==

This plugin connects your site to SearchLift, a service run by Dude Lemon LLC at searchlift.dudelemon.cloud.

* When you click Connect to SearchLift, your browser is sent to searchlift.dudelemon.cloud with your site's address, its REST API address and a one-time code. SearchLift's server then sends that code back to your site to receive the connection key.
* While connected, SearchLift's servers call this plugin's own REST endpoints on your site to read your pages, posts and categories, and to apply the changes you approve or set to apply automatically.
* Once connected, every page visitors see loads SearchLift's tracking script from searchlift.dudelemon.cloud. On each page view it sends SearchLift the page address and title, the referring page, campaign tags in the link, screen size, language, time zone, the clicks made on the page, page speed measurements, and a random visitor ID kept in the browser's local storage. SearchLift's server also reads the browser, device and approximate location (country, region and city) from the request. SearchLift uses this to report where visitors come from, including AI assistants.

Terms of use: https://dudelemon.com/terms
Privacy policy: https://dudelemon.com/privacy

== Changelog ==

= 1.0.0 =
* First release.

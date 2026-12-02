=== Aether SEO ===
Contributors: 8blocks
Tags: seo, llms.txt, schema, sitemap, ai search
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.13
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The SEO plugin built for Google and AI search: titles, schema, sitemaps, llms.txt, AI crawler controls and a GEO score for AI citability.

== Description ==

Aether SEO covers classic SEO and Generative Engine Optimization (GEO) in one lightweight plugin. It prints nothing it does not need: no front-end files apart from the styles of its blocks where you use them, and a 0.4 KB inline script that counts visits from AI answers (switch it off if you like).

Feature guides, pricing and support are at [aetherseoplugin.com](https://www.aetherseoplugin.com/).

**SEO**

* Titles and meta descriptions with templates and variables (%title%, %sep%, %sitename%, %category%…), per post, page, term and archive.
* A focus keyphrase plus up to four related keyphrases per page.
* SEO, GEO and readability scores live in the editor (Flesch reading ease, passive voice, transition words, sentence and paragraph length, inclusive language), also for Elementor, Divi, WPBakery, Bricks, Beaver Builder and ACF content.
* Facebook, LinkedIn and X share previews in the editor.
* Canonical URLs, robots meta (noindex / nofollow) through WordPress's own robots API.
* Open Graph and X (Twitter) cards with a default share image.
* A connected JSON-LD graph: WebSite, Organization or Person, WebPage, Article, author and breadcrumbs.
* FAQ and How-to blocks with FAQPage and HowTo schema, and a table of contents block.
* XML sitemaps (sitemap_index.xml) that leave out noindexed content, with images and hreflang alternates for WPML and Polylang.
* IndexNow: Bing, Yandex and other engines hear about changes the moment you publish (off until you switch it on).
* Redirects: 301, 302, 307, 410 and 451, exact or regex ($1 groups in the target), plus automatic redirects when a published URL changes, and a 404 log.
* A link index with an orphaned-content finder and your most linked pages.
* A bulk editor for titles, descriptions and keyphrases, and CSV export and import of every post's SEO data.
* Site verification for Google, Bing, Yandex, Pinterest and Baidu.
* Breadcrumbs: `[aether_breadcrumbs]` or `aether_seo_breadcrumbs()`. Themes can show the meta description with `aether_seo_description()`.
* A setup wizard, a role manager, an SEO menu in the admin bar and WP-CLI commands (`wp aether-seo`).
* A staging guard: staging, development and local copies are kept out of search automatically.

**GEO: AI search**

* **llms.txt**: a Markdown map of the site for AI assistants (llmstxt.org), built from your published content and rebuilt when it changes.
* **Markdown copies**: every page as clean Markdown at its URL + .md, linked from llms.txt, for AI agents.
* **AI crawler controls**: allow or block GPTBot, ClaudeBot, PerplexityBot, Google-Extended and more, with a one-click "block training only" preset that keeps you in AI search answers.
* **AI traffic**: which pages AI crawlers actually read, and how many visitors ChatGPT, Perplexity, Claude, Gemini and Copilot send you. Counts only, no personal data.
* **GEO score**: checks how quotable each page is for ChatGPT, Perplexity, Gemini and Google AI Overviews: a direct answer up front, question headings, lists, facts, sources, freshness and authorship.
* **AI answer preview**: see the question a page answers, what an AI engine would say from it and the passage it would quote (with your own AI key).
* **Abilities API**: AI agents can analyze pages, read and update SEO fields and add redirects through WordPress's Abilities API and the MCP Adapter, with the same permissions as the screens.

**AI assistant (your own key)**

Title, meta description and image alt text suggestions and the AI answer preview with your own OpenAI, Anthropic or xAI API key, or WordPress's own AI settings. There is no limit on how many you make.

**Multisite**

Activate it on any site of a network, or network activate it. Every site gets its own sitemaps, llms.txt, redirects and caches at its own address, on subdomain, subdirectory and mapped-domain networks. The network tools (defaults for every site, network-wide module switches, the importer on every site at once, a network SEO overview) are part of Aether SEO Premium.

**Speed (Google PageSpeed Insights)**

Test any page of your site from the Speed screen or the editor box: the performance score, Core Web Vitals from real Chrome users, and what to fix first, in plain words. Switch on the fixes it asks for: load the main image first, defer scripts, preconnect, font display, emoji and jQuery Migrate removal.

**Switching from another SEO plugin**

Tools → Import copies titles, descriptions, focus and related keyphrases, canonicals, robots settings, social fields, cornerstone flags, primary categories, title templates and redirects from Yoast SEO, Rank Math, All in One SEO, SEOPress and the Redirection plugin, in batches. The other plugin's data is only read, so you can switch back.

**Aether SEO Premium**

Everything above is free, with no limits and no account. [Aether SEO Premium](https://www.aetherseoplugin.com/pricing/) replaces the free plugin, keeps all your settings, and adds:

* **AI visibility tracking**: asks AI assistants the questions your customers ask, every week, and tracks whether they name you, ahead of which competitors, and whether they cite your site.
* **llms-full.txt**: the full text of every page in one Markdown file, for assistants that read a whole site at once.
* **Brand voice**: teach the AI assistant how you write, and every suggestion follows it.
* **Bulk and automatic alt text**: fill in missing alt text across the media library, and describe new uploads in the background.
* **404 fixes**: one-click redirects suggested from the 404 log.
* **Link suggestions and broken links**: internal link ideas as you write, pages that could link to an orphan, and a broken-link checker.
* **Rich result schema**: Product, Recipe, Event, Course, Software, Service and Job posting, per page or per post type.
* **WooCommerce SEO**: complete Product schema with price, stock, GTIN, MPN, brand and reviews; cart and checkout kept out of search.
* **Local SEO**: one business or many locations, with LocalBusiness schema, opening hours, an address and map shortcode and locations.kml.
* **Video and news sitemaps**: VideoObject schema for YouTube, Vimeo and uploads, a video sitemap and a Google News sitemap.
* **Wikidata entities**: tie pages and the publisher to Wikidata items, so search and AI engines know exactly what you mean.
* **Network tools**: network defaults, network-wide module switches, the importer on every site at once and a network SEO overview.
* **Change history and undo**: every change to an SEO field or setting, who made it, and one-click undo.
* **White-label client reports**: weekly or monthly reports by email under your own brand, printable to PDF.

[Compare Free and Premium](https://www.aetherseoplugin.com/pricing/)

== External services ==

The AI assistant is optional and off until you add an API key or, on WordPress 7.0 and later, connect an AI provider in Settings → Connectors. When you click a suggestion or preview button, the plugin sends the page's title and text (for titles, descriptions and the answer preview) or the image (for alt text) from your site to the provider you chose.

With "WordPress (site AI settings)", the request goes through WordPress's own AI Client to the provider connected in Settings → Connectors, with the credentials saved there; that provider's terms and privacy policy apply. With your own API key, the request goes straight to one of these providers:

* Anthropic: https://api.anthropic.com — [terms](https://www.anthropic.com/legal/commercial-terms), [privacy](https://www.anthropic.com/legal/privacy)
* OpenAI: https://api.openai.com — [terms](https://openai.com/policies/terms-of-use), [privacy](https://openai.com/policies/privacy-policy)
* xAI: https://api.x.ai — [terms](https://x.ai/legal/terms-of-service-enterprise), [privacy](https://x.ai/legal/privacy-policy)

Speed tests are optional. When you click "Run test", the plugin sends the address of the page (a page of your own site) and, if you added one, your Google API key to Google PageSpeed Insights, which loads the page and returns its report:

* Google PageSpeed Insights: https://www.googleapis.com/pagespeedonline/v5/runPagespeed — [terms](https://developers.google.com/terms), [privacy](https://policies.google.com/privacy)

IndexNow is off until you switch it on (Settings → Indexing). Then, when you publish, update or unpublish a page, the plugin sends that page's address and the site's IndexNow key to the IndexNow service, which shares it with the participating search engines (Bing, Yandex, Seznam, Naver and others):

* IndexNow: https://api.indexnow.org/indexnow — [about and terms](https://www.indexnow.org/terms), [Microsoft privacy](https://www.microsoft.com/en-us/privacy/privacystatement)

The AI traffic counter sends nothing outside your site: visits from AI answers are reported by the visitor's browser to your own site's REST API, and only counts per day and page are stored.

Nothing is sent anywhere else.

== Installation ==

1. Install and activate the plugin.
2. Open Aether SEO → Settings and set who publishes the site (Schema tab) and your title templates.
3. Coming from Yoast SEO or Rank Math? Run Aether SEO → Tools → Import, check a few pages, then deactivate the old plugin.

== Frequently Asked Questions ==

= Can I run it next to Yoast SEO or Rank Math? =

Yes, while you move over. As long as another SEO plugin is active, Aether SEO does not print titles, meta, schema or sitemaps, so nothing is printed twice. Redirects, llms.txt and robots.txt rules keep working.

= Is there a paid version? =

Yes. Aether SEO Premium adds AI visibility tracking, rich result schema, WooCommerce and local SEO, bulk alt text, link suggestions, network tools, change history and client reports. Nothing in this free plugin is limited or locked. See [aetherseoplugin.com/pricing](https://www.aetherseoplugin.com/pricing/).

= Where is llms.txt? =

At /llms.txt on each site. It is not a file on disk: it is built from your content and cached until something changes.

= Does blocking AI crawlers remove me from AI search? =

Blocking the "search" crawlers (OAI-SearchBot, Claude-SearchBot, PerplexityBot…) does. Blocking only "training" crawlers (GPTBot, ClaudeBot, Google-Extended, CCBot…) does not. The settings page labels each one.

= My host serves a robots.txt file =

A physical robots.txt in the WordPress folder replaces WordPress's virtual one. Aether SEO warns you when one exists; delete or rename it to use the rules set in the plugin.

== Screenshots ==

1. The dashboard: SEO health, average SEO and GEO scores, AI crawler fetches, visitors from AI answers, and recommendations to work through.
2. The editor box: a search preview, the focus keyphrase, the SEO title and description, and every SEO check in plain words.
3. The GEO score: how easily ChatGPT, Perplexity, Gemini and Google AI Overviews can quote and cite the page.
4. AI traffic: which AI crawlers read your pages and how many visitors AI answers send you, counted on your own site.
5. AI crawler controls: block the crawlers that train AI models while staying in AI search, in one click.
6. Redirects, exact or regex, with hit counts.

== Changelog ==

= 0.2.13 =
* The database schema version is recorded only once every table exists; if a table cannot be created, the plugin tries again on the next request and tells administrators why.
* Table creation never prints database errors during activation.
* The xAI link in the readme points to xAI's API (Enterprise) terms.

= 0.2.12 =
* Regex redirects (with $1 groups in the target) and the speed fixes (featured image priority, deferred scripts, preconnect, font-display, emoji and jQuery Migrate removal) are now free.
* Security: settings posted from Settings, the setup wizard and the import are sanitized before any other code sees them.
* The Person schema @id is built from the site address and the user ID.
* robots.txt points to the WordPress core sitemap through the sitemaps API when Aether's own sitemaps are off.
* Sitemaps, llms.txt and Markdown copies work with plain permalinks (served by query string).
* Fixed a "translation loading triggered too early" notice on the front end when speed fixes were on.
* The free plugin no longer carries code for network-wide settings.

= 0.2.11 =
* Security: everything the plugin prints is escaped where it prints: head tags, breadcrumbs, schema JSON and the admin screens.
* The [aether_site] shortcode escapes its output (esc_url() for URLs, esc_html() for text).
* Confirmation prompts and the select-all box on the Redirects and 404 log screens moved from inline handlers into the admin script.
* The schema JSON and the settings export no longer use the unescaped-slashes and unescaped-Unicode options.
* Updated the Microsoft privacy statement link in the readme.

= 0.2.10 =
* New: aether_seo_description() returns the meta description of the current page or of a given post, for themes.
* Security: redirect regex patterns and kept query strings are sanitized when saved and when redirecting.
* The sitemap's browser view is styled with style attributes instead of a style tag.
* Notices about staging copies and other SEO plugins show only on Aether SEO's screens and the Plugins screen.
* The free plugin no longer adds a Network Admin page that only described Premium.

= 0.2.9 =
* Fixed: shortcodes from any plugin or theme now render in a page's own SEO fields: SEO title, meta description, Open Graph and X titles and descriptions, canonical URL and share image.
* Fixed: shortcodes in the settings render after WordPress has finished loading, so shortcodes that other plugins register late render too.

= 0.2.8 =
* Maintenance release: no changes to the free plugin's features.

= 0.2.7 =
* Fixed: Aether SEO treats only users with the Administrator role as administrators. Editors that a role editor plugin gave the manage_options capability now get only what the Roles tab allows, instead of everything.

= 0.2.6 =
* Fixed: only administrators can see and change the Roles tab. Someone allowed into the settings (an editor given "Settings and tools") can no longer widen their own access.

= 0.2.5 =
* Fixed: the Roles settings now decide both ways. A role left unticked is refused, even when another plugin (a role editor) stored the capability on the role itself.

= 0.2.4 =
* Maintenance release: no changes to the free plugin's features.

= 0.2.3 =
* Maintenance release: no changes to the free plugin's features.

= 0.2.2 =
* Maintenance release: no changes to the free plugin's features.

= 0.2.1 =
* "Colour" is spelled "color" throughout.

= 0.2.0 =
* Fixed: the Roles, IndexNow and Markdown settings were not saved from the settings screen.
* Fixed: importing settings now restores roles.
* Fixed: a post's first speed test saved an empty extra entry.
* New: text, URL, color and image URL settings accept shortcodes, including [aether_site field="…"] for the site's name, URL, logo, icon or email.
* New: the organization logo and the default share image take an image URL as well as a library image.
* New: the dashboard shows an SEO health score, the key numbers with 30-day AI traffic trends, and recommendations of what to fix, most important first.
* New: the speed tester runs the mobile and desktop tests at once and shows them side by side.

= 0.1.4 =
* Markdown copies read the same content as the analysis, so pages whose copy lives in the theme or a page builder get complete copies.

= 0.1.3 =
* Code comments explain each coding-standards exception, for the WordPress.org review. No changes to how the plugin works.

= 0.1.2 =
* Licenses and updates name Aether SEO Premium by its store ID.

= 0.1.1 =
* The plugin's home page is now aetherseoplugin.com.

= 0.1.0 =
* First release.

=== TextTwin: AI-Readable Pages, Markdown and llms.txt ===
Contributors: fixitusman
Tags: llms.txt, markdown, ai seo, ai agents, geo
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.2
Stable tag: 1.2.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gives every page a clean text copy that AI tools like ChatGPT and Claude can read. Works alongside Yoast SEO, Rank Math and other SEO plugins.

== Description ==

https://youtu.be/AhIFut0YbhU

When an AI tool like ChatGPT or Claude reads a WordPress page, it has to dig through menus, pop-ups, scripts and page builder code to find your actual words. It often misses steps or mixes in menu text.

TextTwin gives every page you choose a clean text copy, its "text twin": just your headings, text, lists, tables, links and videos. AI tools read the twin quickly and correctly. Your visitors see nothing different.

Your SEO plugin can already make an llms.txt list of your pages. TextTwin does the part it doesn't: it makes every page itself readable by AI.

= How AI tools get the clean copy =

* **A note in each page**: every included page carries a short "LLM/AI Agent Notice", alternate links and a Link header, all pointing AI tools to its clean copy.
* **A hidden note for AI chat tools**: ChatGPT and Gemini skip the page head, so each page also carries a short note at the top of its body that only AI tools read. It is hidden from people and gives the exact address of the page's clean copy.
* **Fixed addresses**: each copy is also at /llms-guides/page-slug.txt and at the page's own address with .md added, as the llms.txt standard suggests.
* **A list of every page**: an llms.txt index, grouped into sections with a one-line summary for each item, plus llms-full.txt with everything in one file.

= Works alongside your SEO plugin =

If Yoast SEO, All in One SEO, Rank Math, SEOPress PRO or another plugin already makes your llms.txt, TextTwin leaves it alone. It keeps making the page copies and puts its own list at /llms-guides.txt. There is nothing to switch off and nothing to choose.

= Built for help centers and knowledge bases =

TextTwin recognizes popular help center plugins on its own, including Heroic Knowledge Base and BetterDocs, as well as Echo Knowledge Base. It groups articles by category, in the order your help center already uses, and links between articles point to their clean copies. It also works with posts, pages, products and any other public content type.

= Safe by design =

* **Nothing changes for visitors**: no scripts, styles, buttons or pop-ups are added to your pages, and the AI note is hidden in every browser.
* **Safe with page caches and CDNs**: every copy has its own address, so a cache can never mix it up with your real pages.
* **Safe for Google**: the copies are marked noindex, so they never compete with your real pages. Each copy names its page as the source.
* **Private stays private**: drafts, private, password-protected and scheduled content never appear, and copies are always built as a logged-out visitor. If a login wall or maintenance mode blocks your site, it blocks the copies too, and pages locked by MemberPress, Paid Memberships Pro, Restrict Content Pro or WooCommerce Memberships are left out.
* **Light on your site**: no files are written. Copies are built on request and kept in one small compressed cache, which never loads on normal page views.
* **Clean removal**: deleting the plugin removes everything it stored, including its settings and cache.
* **Email addresses stay hidden**: addresses in your content are replaced with "[email protected]" in the copies, the way Cloudflare protects them on your pages, so bots reading the copies cannot collect them.
* **Nothing sent anywhere**: TextTwin never contacts an outside service.

= Simple to set up =

The settings page has just three options, and everything else is worked out for you. To leave out a single page, tick one box on its edit screen. Pages set to noindex in Yoast SEO, Rank Math or SEOPress are left out on their own.

TextTwin reads content from both WordPress editors and from Elementor, including synced patterns and shortcodes.

= For developers =

* Change any built-in choice with the `texttwin_settings` filter, such as the section order, the folder name or the item limit.
* Optional: set `answer_markdown` to 1 in that filter to answer requests that ask for Markdown (`Accept: text/markdown`) with the clean copy at the page's normal address. It is off by default because some server and CDN caches ignore "do not store" headers. Only turn it on when your caching respects Cache-Control.
* Leave out any post with the `texttwin_is_public` filter.
* Turn off the hidden note for AI tools by setting `body_notice` to 0 in the `texttwin_settings` filter.
* Keep email addresses in the copies by setting `hide_emails` to 0 in the same filter.
* WP-CLI: `wp texttwin status`, `wp texttwin rebuild` and `wp texttwin print index|full|slug`.

== Installation ==

1. Go to Plugins > Add New Plugin, search for TextTwin, then click Install Now and Activate.
2. Go to Settings > TextTwin.
3. Tick the content to include, write one sentence about your site, and click Save Changes.
4. Open the links under Your Files to see the results.

== Frequently Asked Questions ==

= What does TextTwin actually make? =

A clean text copy of every page you include, built from the page itself. For example, yoursite.com/docs/getting-started/ gets a copy at yoursite.com/llms-guides/getting-started.txt. Copies update on their own whenever you edit a page.

= How does an AI tool know the clean copy exists? =

Every included page points to its copy in four places: a short note in the page's code, an alternate link, a Link header and a hidden note in the page body that only AI tools read. AI tools can also find every copy through the llms.txt list.

= Do I need to turn off the llms.txt feature in Yoast SEO or Rank Math? =

No. TextTwin notices it and leaves your llms.txt to that plugin, while still making the page copies.

= Will this change what my visitors see? =

No. People always get your normal pages. TextTwin adds nothing visible to your site. The note for AI tools uses the standard hidden attribute, so browsers never show it.

= Will the copies show up in Google search? =

No. The copies are marked noindex, so search engines leave them out and keep ranking your real pages. Your llms.txt list stays visible to search engines.

= Is my private content safe? =

Yes. Copies are built only from published, public content, as a logged-out visitor would see it. If a login wall, maintenance mode or membership plugin blocks a page, its copy is blocked or left out too.

= Will it slow down my site or fill up my database? =

No. Normal page views only read a small lookup list to add the note. The copies live in one compressed cache, about 33 KB for 64 help articles in our tests, and only one rebuild ever runs at a time.

= Does llms.txt help with AI SEO or GEO? =

It helps AI tools find and read your content when they visit your site. Google has said its AI Overviews do not need llms.txt, so treat it as a way to make your content easy for AI tools to use, not as a ranking factor.

= How many pages can it handle? =

Up to 2,000 pages by default. If a site has more, the settings page says how many were left out. Developers can raise the limit with the `texttwin_settings` filter.

= Does TextTwin send my content anywhere? =

No. TextTwin only answers visitors to your own site. It never contacts an outside service.

== Screenshots ==

1. A modern page hides its guide inside 180,759 characters of code, and AI tools have to dig through all of it.
2. Step 1: install and activate it like any other plugin.
3. Step 2: pick what to include, add one sentence about your site, then save.
4. Step 3: your AI files are ready straight away, with nothing to upload.
5. Every page gets a text twin with the same words and none of the clutter.
6. A hidden note in each page's code tells AI tools where the clean copy lives.
7. Already using Yoast SEO or Rank Math? TextTwin leaves their llms.txt alone and adds the page copies.
8. Keep any page out with one tick on its edit screen.
9. Safe by design: visitors see no change, and Google keeps ranking your real pages.

== Changelog ==

= 1.2.5 =
* The settings page now lists the author's other free plugins, MediaXray and YouWall.
* After TextTwin has worked for a few days, its settings page asks once for a review. If you choose Maybe later, it asks once more after a month and then never again.

= 1.2.4 =
* The Markdown copies at each page's address with .md added are now sent as plain text, the same as the .txt copies. Gemini could not open them before because it rejects files marked as Markdown. The content is unchanged.

= 1.2.3 =
* Email addresses in the plain text copies are now replaced with "[email protected]", the way Cloudflare's email protection hides them on the HTML pages. Before, a bot could collect addresses from the copies that the pages kept hidden. Developers can turn this off with `hide_emails` in the `texttwin_settings` filter.

= 1.2.2 =
* The plain text copies no longer send a canonical header that points to the HTML page. Some AI tools followed it and skipped the copy, even though they could read llms-full.txt. The copies stay noindex, and each one still names its page as the source.

= 1.2.1 =
* The note for AI tools now sits at the top of the page body, so AI tools read it before the page itself, and it asks them more clearly to use the clean copy. Themes that do not support this get it at the end of the page, as before. Nothing changes for visitors or for your layout.

= 1.2.0 =
* Each included page now ends with a short note that only AI tools read, with the exact address of its clean copy. People never see it. ChatGPT and Gemini skip the page head, where the other pointers live, and only open addresses they can see written out, so this lets them find the clean copy on their own.

= 1.1.0 =
* Works alongside Yoast SEO, All in One SEO, Rank Math, SEOPress PRO and other llms.txt plugins: if one already makes your llms.txt, TextTwin leaves it alone and keeps its own list at /llms-guides.txt. No more alerts asking you to switch features off.
* Sites behind a login wall, in maintenance mode or with membership plugins keep their content private: copies follow the same rules as the pages.
* Every included page now has a Link header pointing to its clean copy.
* Faster on big sites: page views read a small lookup list, and only one rebuild runs at a time while visitors get the previous copy.
* Pages left out or set to noindex by code, bulk edits or imports drop out at once.
* The settings page shows which plugin makes each file, and tells you if a large site goes over the page limit, which is now 2,000 pages.
* For developers: optional Markdown answers at a page's normal address (`answer_markdown`), off by default.

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.2.5 =
Adds a list of the author's other free plugins to the settings page.

= 1.2.4 =
Lets Gemini open the .md copies of your pages. Nothing changes for visitors.

= 1.2.3 =
Hides email addresses in the plain text copies, so bots cannot collect them there. Nothing changes for visitors.

= 1.2.2 =
Helps ChatGPT and other AI tools open each page's plain text copy instead of skipping it. Nothing changes for visitors or search results.

= 1.2.1 =
AI tools now see the note about each page's clean copy before they read the page. Nothing changes for your visitors.

= 1.2.0 =
Helps ChatGPT and Gemini find each page's clean copy on their own, with a short note that only AI tools read. Nothing changes for your visitors.

= 1.1.0 =
TextTwin now works alongside your SEO plugin's llms.txt instead of asking you to switch it off, keeps member-only pages private, and runs faster on big sites.

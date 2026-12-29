=== TextTwin: AI-Readable Pages, Markdown and llms.txt ===
Contributors: fixitusman
Tags: llms.txt, markdown, ai seo, ai agents, geo
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gives every page a clean text copy that AI tools like ChatGPT and Claude can read. Works alongside Yoast SEO, Rank Math and other SEO plugins.

== Description ==

https://youtu.be/AhIFut0YbhU

When an AI tool like ChatGPT or Claude reads a WordPress page, it has to dig through menus, pop-ups, scripts and page builder code to find your actual words. It often misses steps or mixes in menu text.

TextTwin gives every page you choose a clean text copy, its "text twin": just your headings, text, lists, tables, code, links and videos. AI tools read the twin quickly and correctly. Your visitors see nothing different.

Your SEO plugin can already make an llms.txt list of your pages. TextTwin does the part it doesn't: it makes every page itself readable by AI.

= How AI tools get the clean copy =

* **A note in each page**: every included page carries a short "LLM/AI Agent Notice", alternate links and a Link header, all pointing AI tools to its clean copy.
* **A hidden note for AI chat tools**: ChatGPT and Gemini skip the page head, so each page also carries a short note at the top of its body that only AI tools read. It is hidden from people and gives the exact address of the page's clean copy.
* **Fixed addresses**: each copy is also at /llms-guides/page-slug.txt and at the page's own address with .md added, as the llms.txt standard suggests.
* **A list of every page**: an llms.txt index, grouped into sections with a one-line summary for each item, plus llms-full.txt with everything in one file.

= Check that AI tools can get in =

A firewall, a host or a security plugin can turn AI tools away without telling you. The AI Access tab opens one of your pages under the names of ChatGPT, Claude and Perplexity, and shows which ones get in. It also reads the robots.txt your visitors really get, including rules that Cloudflare adds.

If something is blocked, you get numbered steps for your own case, such as Cloudflare, Wordfence or your host, with the text to copy and a way to undo it. If the rule is in the robots.txt that WordPress makes, one button lets the tools in. No step turns off your firewall, and TextTwin never edits your files. The check runs only when you click the button, and it only opens your own site.

= See if it is working =

The Overview compares this month with the one before and says it in plain words: getting better, steady, going down, or too early to tell. It uses real counts from your own site: how often AI tools open your copies, how many people arrive from ChatGPT, Perplexity and other AI tools, and how much less an AI tool has to read.

= People still land on your real page =

When someone clicks a link to a text copy in an AI chat, TextTwin sends them to the page itself, with your design and menus. AI tools keep getting the text. Each copy also names its page as the source, and the list asks AI tools to link there.

= See which AI tools read your site =

The settings page shows how often ChatGPT, Claude, Perplexity and other AI tools opened your text copies in the last 7 and 30 days. It also lists the pages they open most, so you can see what AI tools find useful on your site. It counts people who arrive from AI tools too, and shows where they land. TextTwin stores just the AI tool's name, the day and the address that was opened. It never stores IP addresses or anything else about a person, and nothing leaves your site.

= Works alongside your SEO plugin =

If Yoast SEO, All in One SEO, Rank Math, SEOPress PRO or another plugin already makes your llms.txt, TextTwin leaves it alone. It keeps making the page copies and puts its own list at /llms-guides.txt. There is nothing to switch off and nothing to choose.

= Built for help centers and knowledge bases =

TextTwin recognizes popular help center plugins on its own, including Heroic Knowledge Base and BetterDocs, as well as Echo Knowledge Base. It groups articles by category, in the order your help center already uses, and links between articles point to their clean copies. It also works with posts, pages and any other public content type. WooCommerce products include their price, availability and options.

= Safe by design =

* **Nothing changes for visitors**: no scripts, styles, buttons or pop-ups are added to your pages, and the AI note is hidden in every browser.
* **Safe with page caches and CDNs**: every copy has its own address, so a cache can never mix it up with your real pages.
* **Safe for Google**: the copies are marked noindex, so they never compete with your real pages. Each copy names its page as the source.
* **Private stays private**: drafts, private, password-protected and scheduled content never appear, and copies are always built as a logged-out visitor. If a login wall or maintenance mode blocks your site, it blocks the copies too, and pages locked by MemberPress, Paid Memberships Pro, Restrict Content Pro or WooCommerce Memberships are left out.
* **Light on your site**: no files are written. Copies are kept in a small compressed cache, which never loads on normal page views, and only pages you change are converted again.
* **Clean removal**: deleting the plugin removes everything it stored, including its settings and cache.
* **Email addresses stay hidden**: addresses in your content are replaced with "[email protected]" in the copies, the way Cloudflare protects them on your pages, so bots reading the copies cannot collect them.
* **Nothing sent anywhere**: TextTwin never contacts an outside service. The AI access check only opens your own site.

= Simple to set up =

The settings page has just three options, and everything else is worked out for you. To leave out a single page, tick one box on its edit screen. Pages set to noindex in Yoast SEO, Rank Math or SEOPress are left out on their own.

TextTwin reads content from both WordPress editors and from Elementor, including synced patterns and shortcodes. FAQ questions, code and image descriptions are kept. If a page has no text TextTwin can read, it gets no copy, AI tools are sent to the page itself, and the Overview tells you which page it is.

New sites start with both pages and posts included. The WooCommerce cart, checkout and account pages are always left out.

= For developers =

* Change any built-in choice with the `texttwin_settings` filter, such as the section order, the folder name or the item limit.
* Optional: set `answer_markdown` to 1 in that filter to answer requests that ask for Markdown (`Accept: text/markdown`) with the clean copy at the page's normal address. It is off by default because some server and CDN caches ignore "do not store" headers. Only turn it on when your caching respects Cache-Control.
* Leave out any post with the `texttwin_is_public` filter.
* Supply the HTML of content kept outside the editor, such as custom fields or another page builder, with the `texttwin_html` filter. It receives the HTML found so far and the post.
* Turn off the hidden note for AI tools by setting `body_notice` to 0 in the `texttwin_settings` filter.
* Keep email addresses in the copies by setting `hide_emails` to 0 in the same filter.
* Turn off the AI visit counts by setting `count_visits` to 0 in the same filter.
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

No. Normal page views only read a small lookup list to add the note. The copies live in a small compressed cache. When you edit a page, only that page is converted again, in the background, and only one refresh ever runs at a time.

= Does "Getting better" prove that TextTwin helps? =

It shows that AI tools do more with your site than before, which is what TextTwin is for. It cannot prove the cause, because new content or a mention elsewhere can also bring them. It also cannot see how often AI tools mention you. When there are too few visits to compare, TextTwin says so instead of guessing.

= Can following the fix steps harm my site? =

The steps change only what keeps the AI tools out, and each one tells you how to undo it. They never ask you to turn off a firewall or edit your .htaccess file. Where only your host can make a change safely, you get a message to send them.

= How sure is the AI access check? =

It is a strong hint, not proof. The check uses each AI tool's name, but it runs from your own server. A firewall that also looks at network addresses can treat the real tool differently. A real visit on the AI Visits tab is the surest sign that a tool gets in.

= Why does the AI visits box show fewer visits than my server logs? =

TextTwin can only count visits that reach WordPress. If a page cache or CDN answers a request for a text copy, WordPress never sees it, so the box shows the lowest number of visits rather than every one. It also counts only AI tools that name themselves when they visit.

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
10. The Overview tells you if it is working, from real counts on your own site.
11. See how many AI visits your text copies get each day, and which AI tools they come from.
12. The AI Access tab shows which AI tools can open your site, with steps to fix a block.
13. See how many people come from ChatGPT and other AI tools, and where they land.

== Changelog ==

= 1.4.0 =
* New: the AI Access tab checks whether ChatGPT, Claude and Perplexity can open your site. It finds blocks from firewalls, hosts, security plugins and robots.txt, including rules that Cloudflare adds.
* New: every block comes with numbered steps to fix it, text to copy, and a way to undo it. One button lets AI tools in when WordPress makes your robots.txt.
* New: the Overview tells you if it is working, by comparing this month with the one before.
* New: TextTwin counts people who arrive from ChatGPT, Perplexity and other AI tools, and the pages they land on.
* Fixed: "Discourage search engines" was reported as a robots.txt block. WordPress uses a noindex tag for it, and the new check explains that.

= 1.3.0 =
* New look: the settings page now has an Overview with number tiles, a daily chart of AI visits and a chart of which AI tools read your site, plus AI Visits, Settings and More plugins tabs.
* New: the settings page shows which AI tools opened your text copies in the last 7 and 30 days, and which pages they open most. Only the tool's name, the day and the address are stored, never IP addresses.
* Fixed: questions in FAQ and accordion sections were missing from the copies.
* Fixed: a page with no text in the WordPress editor got an empty copy, and AI tools were sent to it. They now get the page itself, and the Overview names those pages.
* Fixed: a new post now points AI tools to its copy straight away.
* New: people who click a link to a text copy in an AI chat land on the real page. AI tools still get the text.
* New: code keeps its line breaks and indentation, images leave their descriptions, and WooCommerce products include price, availability and options.
* New sites now start with pages as well as posts. Sites already using TextTwin keep the content they chose.
* Much faster on large sites: an edit converts only the page you changed, in the background.
* The robots.txt check now also finds rules that block only the text copies.
* The review request now waits until AI tools have opened your copies a few times, so it only asks once TextTwin is visibly working.
* Tested with WordPress 7.2.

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

= 1.4.0 =
Find out if ChatGPT, Claude and Perplexity are blocked from your site, get steps to fix it, and see how many people AI tools send you.

= 1.3.0 =
More complete text copies (FAQs, code, images), a new settings screen with AI visit charts, and people from AI chats now land on your real pages.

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

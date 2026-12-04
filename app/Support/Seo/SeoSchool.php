<?php

namespace App\Support\Seo;

/**
 * SEO School: short plain-English lessons for an owner with no SEO background, written for
 * Panmotive specifically. Each lesson ends with one thing to do now and a link to the screen for it.
 * The text is fixed here in code (trusted HTML), not edited by users.
 */
final class SeoSchool
{
    /** @return array<string, array{title: string, minutes: int, summary: string, body: string, action: array{0: string, 1: string}}> */
    public static function lessons(): array
    {
        return [
            'what-is-seo' => [
                'title' => 'What SEO is, and how Google picks who ranks',
                'minutes' => 4,
                'summary' => 'The three things Google looks at, in plain English.',
                'body' => <<<'HTML'
<p><strong>SEO</strong> (search engine optimisation) means making Panmotive the answer Google wants to show when someone searches for a part. Nobody can pay Google for these normal results. They are earned.</p>
<h2>Google looks at three things</h2>
<ol>
<li><strong>Can I read it?</strong> Google sends a robot to visit pages. Panmotive already handles this for you: the sitemap, robots.txt, fast pages and clean addresses.</li>
<li><strong>Is it the best answer?</strong> Does the page clearly match the search ("2018 Civic headlights"), with real parts, prices, photos and fitment? Your vehicle pages and listing quality rules do this.</li>
<li><strong>Do others trust it?</strong> Links from other websites, people clicking and staying, good reviews. This grows slowly over months.</li>
</ol>
<h2>What this means for you</h2>
<p>Most of the technical work is automatic. Your job is the part only a person can do: good words on the important pages, helpful guides, complete listings from sellers, and getting the word out. A few focused hours a week, kept up for months, beats a big push once.</p>
HTML,
                'action' => ['Open this week’s To-Do', 'admin.seo.todo'],
            ],
            'search-console' => [
                'title' => 'Reading your Google numbers',
                'minutes' => 4,
                'summary' => 'Clicks, times seen, click rate and position, and what is normal.',
                'body' => <<<'HTML'
<p>Your Dashboard shows four numbers from Google Search Console.</p>
<ul>
<li><strong>Times seen (impressions):</strong> how often Panmotive appeared in someone's results, even if they didn't scroll to it. This grows first.</li>
<li><strong>Clicks:</strong> people who actually came to Panmotive. This grows after impressions.</li>
<li><strong>Click rate:</strong> clicks ÷ times seen. 1–3% is normal for a new shop; on page 1 aim for 3–8%.</li>
<li><strong>Average position:</strong> where you appear. 1–10 is page 1, 11–20 is page 2. Lower is better. It mixes every search together, so look at single searches in Keywords and the Rank tracker.</li>
</ul>
<h2>What is normal for a new site</h2>
<p>Month 1: Google discovers pages; numbers are tiny. Months 2–3: impressions climb, positions are mostly 20–60. Months 4–6: the first searches reach page 1 and clicks start to matter. Don't judge a change after a few days; compare month to month.</p>
HTML,
                'action' => ['Open the Dashboard', 'admin.seo.dashboard'],
            ],
            'keywords' => [
                'title' => 'Choosing the words to target',
                'minutes' => 5,
                'summary' => 'Why “2018 Civic tail lights” beats “car parts”.',
                'body' => <<<'HTML'
<p>A <strong>keyword</strong> is simply what people type. Short, general words like "car parts" are searched a lot, but giant stores own them. Long, exact searches like "2018 honda civic tail lights" are searched less, yet the person knows exactly what they want and is ready to buy, and big stores often answer them badly.</p>
<h2>Target long, exact searches</h2>
<ul>
<li>Year + make + model + part: "2020 camry front lip"</li>
<li>Part + problem: "civic tail light condensation fix"</li>
<li>Brand + part: "yofer side skirts accord"</li>
</ul>
<h2>Where to find them</h2>
<p>The Keywords tab shows what shoppers type into Panmotive and, once connected, what they type into Google. "Almost on page 1" on the Dashboard shows searches where you are close to winning. Those are the best targets of all.</p>
HTML,
                'action' => ['Open Keywords', 'admin.seo.keywords'],
            ],
            'titles' => [
                'title' => 'Writing a Google title and description that get clicks',
                'minutes' => 4,
                'summary' => 'The blue headline and the gray text: a simple recipe.',
                'body' => <<<'HTML'
<p>Your Google <strong>title</strong> is the blue headline; the <strong>description</strong> is the gray text under it. Together they are your shop window in the results.</p>
<h2>A simple recipe</h2>
<ul>
<li><strong>Title (30–65 characters):</strong> the exact search first, then what makes you different. "2018 Honda Civic Tail Lights – LED, Plug & Play".</li>
<li><strong>Description (70–160 characters):</strong> how many parts, a starting price, and a reason to trust you. "Shop 24 tail lights for the 2018 Civic from $89. Fitment checked, Fit Guarantee on every order."</li>
</ul>
<h2>Avoid</h2>
<p>CAPITALS, "BEST PRICE!!!", stuffing the same word five times, or promising something that isn't true. Google rewrites titles that look spammy, and people skip them.</p>
HTML,
                'action' => ['Edit your biggest pages', 'admin.seo.pages'],
            ],
            'vehicle-pages' => [
                'title' => 'Why vehicle pages matter most for a parts shop',
                'minutes' => 3,
                'summary' => 'Your biggest SEO asset is already built. Here is how to use it.',
                'body' => <<<'HTML'
<p>Car owners search by their car. Panmotive builds a page for every make, model, year and part type that has listings, like <em>/parts/honda/civic/2018/headlights</em>. That is thousands of exact answers, and each one improves as sellers add parts.</p>
<h2>How to help them</h2>
<ul>
<li>Put your own words on the pages with the most parts (Pages tab → Edit → "Write a draft for me").</li>
<li>Ask sellers for complete fitment: a part with no fitment can't appear on vehicle pages.</li>
<li>Link to strong vehicle pages from banners, guides and social posts.</li>
</ul>
<p>Pages with only one listing stay away from Google until they have two, so Google never sees thin pages.</p>
HTML,
                'action' => ['Open Pages', 'admin.seo.pages'],
            ],
            'listings' => [
                'title' => 'Listing quality: the sellers’ part of SEO',
                'minutes' => 3,
                'summary' => 'Photos, descriptions and fitment decide what Google sees.',
                'body' => <<<'HTML'
<p>Panmotive writes the Google title and description of every listing automatically from the seller's facts. But a listing is only offered to Google once it has a <strong>photo</strong>, a <strong>real description</strong>, a <strong>category</strong> and <strong>fitment</strong> (or "universal").</p>
<p>The Listings tab shows which stores have listings waiting, and the Remind button sends them a friendly email with a link to fix them. Sellers also see a "Not on Google" badge on each listing.</p>
<h2>Good listings also sell more</h2>
<p>Several photos, the part number, the exact fitment and an honest condition reduce returns and questions. That is good for buyers, sellers and Google.</p>
HTML,
                'action' => ['Open Listings', 'admin.seo.listings'],
            ],
            'guides' => [
                'title' => 'How to write a guide people actually read',
                'minutes' => 5,
                'summary' => 'Answer one question well, then show the parts.',
                'body' => <<<'HTML'
<p>Guides catch people earlier: they are still asking a question ("how do I install LED tail lights on my Camry?"). Answer it well and they buy the parts from you.</p>
<h2>A good guide</h2>
<ul>
<li><strong>Answers one question.</strong> Put the search words in the title and the first sentence.</li>
<li><strong>Uses headings for each step</strong> and short paragraphs. People scan.</li>
<li><strong>Is honest and safe.</strong> If a detail depends on the exact car, say "check your owner's manual". Mention safety (battery, jack stands, airbags).</li>
<li><strong>Shows the matching parts</strong> underneath. Pick the parts page in the editor.</li>
<li><strong>Has 600–1,200 words.</strong> Long enough to be complete, not padded.</li>
</ul>
<p>"Write a draft for me" gives you a solid first draft in a minute. Always read it and fix anything that isn't right. A guide with a mistake hurts trust.</p>
HTML,
                'action' => ['Open Guides', 'admin.seo.guides'],
            ],
            'backlinks' => [
                'title' => 'Getting other websites to link to you',
                'minutes' => 5,
                'summary' => 'Safe, free ways to earn links, and what never to do.',
                'body' => <<<'HTML'
<p>A <strong>backlink</strong> is another website linking to Panmotive. Google treats it like a recommendation. A few links from real car websites are worth more than hundreds from junk sites.</p>
<h2>Safe ways to earn links</h2>
<ul>
<li><strong>Your sellers:</strong> ask each seller to link to their Panmotive store from their own website and social profiles.</li>
<li><strong>Car clubs and forums</strong> (model-specific Facebook groups, Reddit, owner forums): answer questions helpfully and share a guide when it truly helps. Never spam.</li>
<li><strong>YouTube:</strong> install videos with a link to the guide and parts in the description.</li>
<li><strong>Local press and car meets:</strong> sponsor a meet, get listed on the event page.</li>
<li><strong>Suppliers and brands:</strong> ask brands you sell to list Panmotive as a place to buy.</li>
</ul>
<h2>Never</h2>
<p>Never buy links, join "link exchange" schemes or pay for "1,000 backlinks". Google can penalise the whole site, and recovering takes months.</p>
HTML,
                'action' => ['Write a guide worth sharing', 'admin.seo.guides'],
            ],
            'social' => [
                'title' => 'Using social media to help Google',
                'minutes' => 3,
                'summary' => 'Social posts don’t rank you directly, but they help a lot.',
                'body' => <<<'HTML'
<p>Likes and shares are not a direct Google signal, but social media helps in three ways: people discover Panmotive and later search for it by name, your posts get shared into forums and blogs (links), and a guide that gets visits early is found by Google faster.</p>
<h2>A simple routine</h2>
<ul>
<li>Every new guide: one post on Instagram, Facebook and in one relevant owners' group.</li>
<li>Every week: one "fresh parts for your car" post linking to a vehicle page, like "New for the 2018–2022 Accord".</li>
<li>Put your Facebook, Instagram, YouTube and X addresses on the Setup tab so Google connects them to Panmotive.</li>
</ul>
HTML,
                'action' => ['Add your social pages', 'admin.seo.index'],
            ],
            'mistakes' => [
                'title' => 'Mistakes that get sites punished',
                'minutes' => 3,
                'summary' => 'What to avoid so all your work keeps counting.',
                'body' => <<<'HTML'
<ul>
<li><strong>Copying text</strong> from other sites or manufacturers word for word. Write your own; the AI drafts are a starting point, then make them yours.</li>
<li><strong>Keyword stuffing:</strong> repeating "civic headlights" again and again. Write for people.</li>
<li><strong>Buying links</strong> or fake reviews. Google is very good at spotting both.</li>
<li><strong>Hundreds of empty pages.</strong> Panmotive keeps thin pages away from Google for you. Don't create pages with nothing on them.</li>
<li><strong>Changing web addresses</strong> without forwarding the old ones. Panmotive forwards removed listings for you; never rename guides' addresses once they rank.</li>
<li><strong>Hiding text</strong> or showing Google something different from what people see.</li>
</ul>
<p>Honest, useful pages always win in the long run.</p>
HTML,
                'action' => ['Check Site health', 'admin.seo.health'],
            ],
            'timeline' => [
                'title' => 'How long SEO takes, and how to stay on track',
                'minutes' => 3,
                'summary' => 'What to expect in months 1, 3, 6 and 12.',
                'body' => <<<'HTML'
<p>SEO is slow at first and then builds on itself. Most new shops see:</p>
<ul>
<li><strong>Month 1:</strong> Google finds your pages. Do the setup, connect Search Console, fix Site Health.</li>
<li><strong>Months 2–3:</strong> impressions climb. Write your own words on the top 20 pages, publish a guide a week, get sellers to complete listings.</li>
<li><strong>Months 4–6:</strong> first searches reach page 1; clicks and sales from Google begin. Push "almost on page 1" searches.</li>
<li><strong>Months 6–12:</strong> steady growth. Keep guides coming, earn links, track your key searches.</li>
</ul>
<h2>Your weekly rhythm (about 2 hours)</h2>
<ol><li>Do the 5 jobs on the To-Do.</li><li>Publish one guide.</li><li>Share it once on social media.</li><li>Glance at the Rank tracker.</li></ol>
<p>Read the Monthly Report on the 3rd of each month to see the trend.</p>
HTML,
                'action' => ['Open this week’s To-Do', 'admin.seo.todo'],
            ],
        ];
    }
}

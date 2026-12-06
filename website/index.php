<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$act = (string) ( cfg( 'payments' )['activation_time'] ?? 'a few hours' );

// --- Structured data: software product + offers + FAQ (SEO + GEO) ---
$plans       = (array) cfg( 'plans', array() );
$prices      = array();
$plan_offers = array();
foreach ( $plans as $slug => $p ) {
	$num = price_number( $p['price'] ?? '' );
	if ( '' === $num ) {
		continue;
	}
	$prices[]      = (int) $num;
	$plan_offers[] = array(
		'@type'        => 'Offer',
		'name'         => ( $p['name'] ?? ucfirst( (string) $slug ) ) . ' plan',
		'price'        => $num,
		'priceCurrency' => 'PKR',
		'url'          => site_url( 'pricing.php' ),
		'availability' => 'https://schema.org/InStock',
	);
}
$app_schema = array(
	'@type'               => 'SoftwareApplication',
	'@id'                 => site_url() . '/#software',
	'name'                => cfg( 'brand' ),
	'alternateName'       => cfg( 'brand_full' ),
	'applicationCategory' => 'BusinessApplication',
	'operatingSystem'     => 'WordPress',
	'url'                 => site_url() . '/',
	'description'         => 'A WordPress MCP server that lets Claude, ChatGPT, Cursor and other AI assistants build Elementor pages and manage WordPress SEO, content and media — with one-click undo for every change.',
	'featureList'         => array(
		'Build Elementor pages from a prompt',
		'SEO with Yoast or Rank Math, including schema',
		'One-click undo for every AI change',
		'Content and media management',
		'Works with ACF, Kadence, Astra, GeneratePress and more',
		'White-label for agencies',
	),
	'publisher'           => array( '@id' => site_url() . '/#organization' ),
);
if ( $prices ) {
	$app_schema['offers'] = array(
		'@type'         => 'AggregateOffer',
		'priceCurrency' => 'PKR',
		'lowPrice'      => (string) min( $prices ),
		'highPrice'     => (string) max( $prices ),
		'offerCount'    => (string) count( $plan_offers ),
		'offers'        => $plan_offers,
	);
}
$faqs = array(
	array( 'What is a WordPress MCP server?', 'MCP (Model Context Protocol) is an open standard that lets AI assistants use tools. A WordPress MCP server turns your WordPress site into those tools, so your AI can read and change the site safely. TST MCP is that server: install it, activate your license, and Claude, ChatGPT or Cursor can build pages and manage SEO through well-defined, undoable tools.' ),
	array( 'Which AI assistants work with TST MCP?', 'Any MCP client: Claude (desktop and claude.ai), ChatGPT, Cursor, VS Code, Windsurf and others. You use your own AI subscription; TST MCP does not charge for AI usage.' ),
	array( 'Do I need Elementor?', 'For page building, yes: Elementor (free or Pro). SEO, content, media and most other tools work on any WordPress site.' ),
	array( 'How do I pay for TST MCP?', 'In Pakistan: JazzCash or Easypaisa in PKR. From abroad: Payoneer. After ordering you see the payment details; send the screenshot by upload, WhatsApp or email and your license is usually active within ' . $act . '.' ),
	array( 'Is it safe to let an AI edit my site?', 'Every change is recorded and can be undone. You choose which tools the AI may use, and powerful tools such as files, database and custom code are only on the Premium plan. We still recommend trying big changes on a staging site first.' ),
	array( 'What happens when my license expires?', 'Your pages and content stay exactly as they are. The AI tools pause until you renew.' ),
	array( 'Can I move my license to another site?', 'Yes. Deactivate it on the old site from the License screen, then activate it on the new one.' ),
);
$faq_schema = array( '@type' => 'FAQPage', '@id' => site_url() . '/#faq', 'mainEntity' => array() );
foreach ( $faqs as $f ) {
	$faq_schema['mainEntity'][] = array(
		'@type'          => 'Question',
		'name'           => $f[0],
		'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $f[1] ),
	);
}

page_header(
	'WordPress MCP Server for Claude & ChatGPT',
	'TST MCP is a WordPress MCP server that connects Claude, ChatGPT and Cursor to your site — build Elementor pages and handle WordPress SEO in plain words, with every change undoable. Plans in PKR.',
	'home',
	array( 'canonical' => '', 'schema' => array( $app_schema, $faq_schema ) )
);
?>

<section class="hero">
	<div class="orbs" aria-hidden="true"><span class="orb orb--1"></span><span class="orb orb--2"></span><span class="orb orb--3"></span></div>
	<div class="grid-bg" aria-hidden="true"></div>
	<div class="wrap hero__grid">
		<div>
			<span class="eyebrow"><span class="dot"></span> The WordPress MCP server for AI</span>
			<h1><span class="grad-text">Your AI builds the pages.</span><br>You ship the site.</h1>
			<p class="lead">TST MCP is a <strong>WordPress MCP server</strong> that connects Claude, ChatGPT, Cursor and other AI assistants to your WordPress site. Ask in plain words and the AI builds Elementor pages, writes content and sets up Yoast or Rank Math SEO for you. Every change can be undone in one click.</p>
			<div class="hero__ctas">
				<a class="btn btn--primary btn--lg" href="pricing.php">See plans &amp; order <span class="btn__arrow" aria-hidden="true">&rarr;</span></a>
				<a class="btn btn--secondary btn--lg" href="#how">How it works</a>
			</div>
			<div class="hero__trust"><span>Pay in PKR or via Payoneer</span><span>License active in <?php echo e( $act ); ?></span><span>Undo any AI change</span></div>
			<div class="clients"><span>Works with</span><span class="chip">Claude</span><span class="chip">ChatGPT</span><span class="chip">Cursor</span><span class="chip">VS Code</span><span class="chip">Any MCP client</span></div>
		</div>
		<div class="mock" role="img" aria-label="Example: an AI assistant builds a landing page and sets its SEO with TST MCP">
			<div class="mock__head"><i></i><i></i><i></i><span>AI chat &middot; connected to yoursite.com</span></div>
			<div class="msg msg--user">Build a landing page for our Lahore dental clinic: hero, services, reviews and a booking form. Then set the SEO title and meta for &ldquo;dentist in Lahore&rdquo;.</div>
			<div class="tool">&#9656; create-page &ldquo;Dental Clinic Lahore&rdquo; <b>&check;</b></div>
			<div class="tool">&#9656; add-elementor-sections &times; 5 <b>&check;</b></div>
			<div class="tool">&#9656; rankmath-write: title, meta, focus keyword <b>&check;</b></div>
			<div class="msg msg--ai">Done! The page is live as a draft with 5 Elementor sections, LocalBusiness schema and an SEO score of 86. Want me to add an FAQ section too?</div>
			<div class="mock__float">&#8634; Undo available<small>12 changes recorded</small></div>
		</div>
	</div>
</section>

<section class="section" id="what-is-mcp" aria-labelledby="what-is-mcp-h">
	<div class="wrap" style="max-width:860px;margin-inline:auto;text-align:center">
		<div class="section__head reveal">
			<span class="eyebrow">WordPress MCP server</span>
			<h2 id="what-is-mcp-h">What is a WordPress MCP server?</h2>
			<p>A <strong>WordPress MCP server</strong> turns your website into a set of safe, structured tools that AI assistants can use over the Model Context Protocol (MCP). With TST MCP installed, Claude, ChatGPT, Cursor and any other MCP client connect straight to your WordPress site and build Elementor pages, write posts and pages, manage media and set up Yoast or Rank Math SEO — in plain language. Because it runs as a proper WordPress MCP server rather than copy-pasted code, every AI change is recorded in History and can be undone in one click.</p>
		</div>
	</div>
</section>

<section class="section" id="features">
	<div class="wrap">
		<div class="section__head reveal">
			<span class="eyebrow">What it does</span>
			<h2>WordPress work, <span class="accent-text">done by your AI</span></h2>
			<p>TST MCP gives your AI assistant safe, structured tools for your site, so it edits real Elementor widgets and real SEO fields instead of pasting code.</p>
		</div>
		<div class="cards">
			<div class="card reveal"><div class="icon"><?php echo icon( 'layout' ); ?></div><h3>Elementor pages from a prompt</h3><p>Describe the page; the AI builds sections, columns and widgets in Elementor, using your colours, fonts and global styles. You keep full control in the editor.</p></div>
			<div class="card reveal"><div class="icon icon--cyan"><?php echo icon( 'search' ); ?></div><h3>SEO on autopilot</h3><p>Titles, meta descriptions, focus keywords and social images in Yoast SEO or Rank Math, plus schema markup that search engines understand.</p></div>
			<div class="card reveal"><div class="icon"><?php echo icon( 'undo' ); ?></div><h3>Every change undoable</h3><p>Each AI edit is recorded in History. Changed your mind? Roll back one change or a whole session in one click.</p></div>
			<div class="card reveal"><div class="icon icon--cyan"><?php echo icon( 'chat' ); ?></div><h3>Content and media</h3><p>Write and update posts and pages, manage menus, upload and resize images, add alt text, all from one conversation.</p></div>
			<div class="card reveal"><div class="icon"><?php echo icon( 'plug' ); ?></div><h3>Works with your plugins</h3><p>ACF, Kadence, Astra, GeneratePress, Spectra, forms, redirects and more on the Standard plan and above.</p><span class="tag">Standard+</span></div>
			<div class="card reveal"><div class="icon icon--cyan"><?php echo icon( 'tag' ); ?></div><h3>White label for agencies</h3><p>Put your own name, logo and menu label on the plugin and hide our branding, so clients see your agency.</p><span class="tag">Premium</span></div>
		</div>
	</div>
</section>

<section class="section section--alt" id="screens">
	<div class="wrap">
		<div class="section__head reveal">
			<span class="eyebrow">See it in action</span>
			<h2>From chat to finished page</h2>
			<p>The AI works inside your real WordPress: you can watch every page it builds and every SEO field it fills in.</p>
		</div>
		<div class="shots reveal">
			<?php screenshot( 'hero-chat', 'Claude building an Elementor page through the TST MCP WordPress MCP server' ); ?>
			<div class="shots__col">
				<?php screenshot( 'elementor-result', 'The finished page in Elementor' ); ?>
				<?php screenshot( 'history-undo', 'History screen with one-click undo' ); ?>
			</div>
		</div>
	</div>
</section>

<section class="section" id="benefits">
	<div class="wrap split">
		<div class="reveal">
			<span class="eyebrow">Why TST MCP</span>
			<h2 style="font-size:clamp(28px,3.6vw,42px);margin:14px 0 12px">Save hours on every website</h2>
			<p class="lead">Freelancers, agencies and business owners use TST MCP to turn ideas into published pages in minutes, not days.</p>
			<ul class="checks">
				<li><strong>Faster delivery.</strong> A full landing page with SEO in one conversation instead of an afternoon of dragging widgets.</li>
				<li><strong>Better rankings.</strong> Every page gets a proper title, meta description, focus keyword and schema, so nothing is forgotten.</li>
				<li><strong>Safe by design.</strong> The AI uses checked tools, you choose which tools it may use, and History lets you undo anything.</li>
				<li><strong>No lock-in.</strong> Pages are normal Elementor pages. Stop using the AI any time and everything keeps working.</li>
				<li><strong>Local payment, local support.</strong> Pay with JazzCash or Easypaisa in PKR, or Payoneer from abroad, and get help on WhatsApp.</li>
			</ul>
		</div>
		<div class="reveal"><?php screenshot( 'seo-panel', 'Rank Math / Yoast fields filled in by the AI' ); ?></div>
	</div>
</section>

<section class="section section--alt" id="how">
	<div class="wrap">
		<div class="section__head reveal">
			<span class="eyebrow">How it works</span>
			<h2>Up and running in four steps</h2>
			<p>Payments are confirmed by a real person, so you get a license key within <?php echo e( $act ); ?>.</p>
		</div>
		<div class="steps">
			<div class="step reveal"><span class="step__n">01</span><h3>Choose a plan</h3><p>Pick Basic, Standard or Premium and fill in the short order form.</p></div>
			<div class="step reveal"><span class="step__n">02</span><h3>Pay &amp; send proof</h3><p>Pay by JazzCash, Easypaisa or Payoneer, then upload the screenshot or send it on WhatsApp.</p></div>
			<div class="step reveal"><span class="step__n">03</span><h3>Get your license</h3><p>We check the payment and email your license key and the plugin download.</p></div>
			<div class="step reveal"><span class="step__n">04</span><h3>Connect your AI</h3><p>Install the plugin, activate the key and connect Claude, ChatGPT or Cursor. Start building.</p></div>
		</div>
	</div>
</section>

<section class="section" id="pricing">
	<div class="wrap">
		<div class="section__head reveal">
			<span class="eyebrow">Pricing</span>
			<h2>Simple monthly &amp; yearly plans in PKR</h2>
			<p><?php echo e( cfg( 'currency_note' ) ); ?></p>
		</div>
		<div class="pricing reveal">
			<?php plan_card( 'basic' ); plan_card( 'standard', true ); plan_card( 'premium' ); plan_card( 'custom' ); ?>
		</div>
		<p class="pricing-note"><a href="pricing.php#compare">Compare every feature &rarr;</a></p>
	</div>
</section>

<section class="section section--alt" id="faq">
	<div class="wrap">
		<div class="section__head reveal">
			<span class="eyebrow">FAQ</span>
			<h2>Questions, answered</h2>
		</div>
		<div class="faq reveal">
			<details><summary>What is a WordPress MCP server?</summary><p>MCP (Model Context Protocol) is an open standard that lets AI assistants use tools. A WordPress MCP server turns your WordPress site into those tools, so your AI can read and change the site safely. TST MCP is that server: install it, activate your license, and Claude, ChatGPT or Cursor can build pages and manage SEO through well-defined, undoable tools.</p></details>
			<details><summary>Which AI assistants work with it?</summary><p>Any MCP client: Claude (desktop and claude.ai), ChatGPT, Cursor, VS Code, Windsurf and others. You use your own AI subscription; TST MCP does not charge for AI usage.</p></details>
			<details><summary>Do I need Elementor?</summary><p>For page building, yes: Elementor (free or Pro). SEO, content, media and most other tools work on any WordPress site.</p></details>
			<details><summary>How do I pay?</summary><p>In Pakistan: JazzCash or Easypaisa in PKR. From abroad: Payoneer. After ordering you see the payment details; send the screenshot by upload, WhatsApp or email and your license is usually active within <?php echo e( $act ); ?>.</p></details>
			<details><summary>Is it safe to let an AI edit my site?</summary><p>Every change is recorded and can be undone. You choose which tools the AI may use, and powerful tools such as files, database and custom code are only on the Premium plan. We still recommend trying big changes on a staging site first.</p></details>
			<details><summary>What happens when my license expires?</summary><p>Your pages and content stay exactly as they are. The AI tools pause until you renew.</p></details>
			<details><summary>Can I move my license to another site?</summary><p>Yes. Deactivate it on the old site from the License screen, then activate it on the new one.</p></details>
		</div>
	</div>
</section>

<section class="section">
	<div class="wrap">
		<div class="cta-band reveal">
			<h2>Let your AI build your next page</h2>
			<p>Order today and get your license within <?php echo e( $act ); ?>.</p>
			<div class="hero__ctas" style="justify-content:center;margin:0">
				<a class="btn btn--secondary btn--lg" href="pricing.php">Choose a plan <span class="btn__arrow" aria-hidden="true">&rarr;</span></a>
			</div>
		</div>
	</div>
</section>

<?php
page_footer();

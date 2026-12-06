<?php
/**
 * Shared header and footer.
 */

declare(strict_types=1);

/**
 * Page header.
 *
 * @param string $title       Page title (without the brand).
 * @param string $description Meta description.
 * @param string $active      Nav item to mark: home | pricing | contact.
 */
/** Digits-only from a price string, e.g. "Rs. 2,999" -> "2999". */
function price_number( $value ): string {
	return (string) preg_replace( '/[^0-9]/', '', (string) $value );
}

function page_header( string $title, string $description, string $active = '', array $opts = array() ): void {
	$brand     = (string) cfg( 'brand' );
	$full_title = '' !== $title ? $title . ' | ' . $brand : $brand . ' | ' . cfg( 'brand_full' );

	// --- SEO / GEO: canonical, robots, Open Graph image ---
	$canon_path = $opts['canonical'] ?? basename( (string) ( $_SERVER['SCRIPT_NAME'] ?? 'index.php' ) );
	if ( 'index.php' === $canon_path ) {
		$canon_path = '';
	}
	$canonical   = site_url( $canon_path );
	$og_image    = site_url( $opts['og_image'] ?? 'assets/img/og-default.jpg' );
	$no_index    = (bool) cfg( 'seo_noindex', true ); // Keep the site out of search until launch. Set 'seo_noindex' => false to go live.
	$txn_page    = in_array( $canon_path, array( 'order.php', 'payment.php', 'thank-you.php' ), true );
	$robots      = ( $no_index || $txn_page ) ? 'noindex, nofollow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

	// --- Sitewide structured data (schema.org) ---
	$wa     = preg_replace( '/[^0-9]/', '', (string) cfg( 'whatsapp' ) );
	$org_id = site_url() . '/#organization';
	$web_id = site_url() . '/#website';
	$schema = array(
		array(
			'@type'  => 'Organization',
			'@id'    => $org_id,
			'name'   => cfg( 'parent_name' ),
			'url'    => cfg( 'parent_url' ),
			'logo'   => array( '@type' => 'ImageObject', 'url' => site_url( 'assets/img/tricky-soft-tech-on-light.png' ) ),
			'brand'  => cfg( 'brand_full' ),
			'contactPoint' => array( array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'customer support',
				'telephone'         => '' !== $wa ? '+' . $wa : '',
				'email'             => cfg( 'admin_email' ),
				'areaServed'        => 'PK',
				'availableLanguage' => array( 'English', 'Urdu' ),
			) ),
		),
		array(
			'@type'       => 'WebSite',
			'@id'         => $web_id,
			'url'         => site_url() . '/',
			'name'        => cfg( 'brand' ),
			'description' => $description,
			'inLanguage'  => 'en',
			'publisher'   => array( '@id' => $org_id ),
		),
		array(
			'@type'     => 'WebPage',
			'@id'       => $canonical . '#webpage',
			'url'       => $canonical,
			'name'      => $full_title,
			'description' => $description,
			'isPartOf'  => array( '@id' => $web_id ),
			'inLanguage' => 'en',
		),
	);
	if ( ! empty( $opts['schema'] ) && is_array( $opts['schema'] ) ) {
		foreach ( $opts['schema'] as $node ) {
			$schema[] = $node;
		}
	}
	$schema_json = json_encode(
		array( '@context' => 'https://schema.org', '@graph' => $schema ),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	$nav       = array(
		'home'    => array( 'index.php', 'Home' ),
		'features' => array( 'index.php#features', 'Features' ),
		'how'     => array( 'index.php#how', 'How it works' ),
		'pricing' => array( 'pricing.php', 'Pricing' ),
		'faq'     => array( 'index.php#faq', 'FAQ' ),
		'contact' => array( 'contact.php', 'Contact' ),
	);
	$ts = cfg( 'turnstile' );
	?><!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<script>(function(){try{var t=localStorage.getItem('tst-theme');if(t==='dark'||(!t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)){document.documentElement.setAttribute('data-theme','dark');}}catch(e){}})();</script>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo e( $full_title ); ?></title>
	<meta name="description" content="<?php echo e( $description ); ?>">
	<meta name="robots" content="<?php echo e( $robots ); ?>">
	<meta name="author" content="<?php echo e( cfg( 'parent_name' ) ); ?>">
	<meta name="theme-color" content="#5B5FEF">
	<link rel="canonical" href="<?php echo e( $canonical ); ?>">
	<meta property="og:site_name" content="<?php echo e( $brand ); ?>">
	<meta property="og:title" content="<?php echo e( $full_title ); ?>">
	<meta property="og:description" content="<?php echo e( $description ); ?>">
	<meta property="og:type" content="website">
	<meta property="og:url" content="<?php echo e( $canonical ); ?>">
	<meta property="og:locale" content="en_US">
	<meta property="og:image" content="<?php echo e( $og_image ); ?>">
	<meta property="og:image:width" content="1200">
	<meta property="og:image:height" content="630">
	<meta property="og:image:alt" content="<?php echo e( $brand . ' — ' . cfg( 'brand_full' ) ); ?>">
	<meta name="twitter:card" content="summary_large_image">
	<meta name="twitter:title" content="<?php echo e( $full_title ); ?>">
	<meta name="twitter:description" content="<?php echo e( $description ); ?>">
	<meta name="twitter:image" content="<?php echo e( $og_image ); ?>">
	<link rel="icon" href="assets/img/tst-mcp-icon.png" type="image/png">
	<link rel="apple-touch-icon" href="assets/img/tst-mcp-icon.png">
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;700&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="assets/css/site.css?v=2">
	<?php if ( ! empty( $ts['site_key'] ) ) : ?>
		<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
	<?php endif; ?>
	<script type="application/ld+json"><?php echo $schema_json; ?></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="nav" id="nav">
	<div class="wrap nav__inner">
		<a class="brand" href="index.php" aria-label="<?php echo e( $brand ); ?> home">
			<img class="brand__logo brand__logo--light" src="assets/img/tst-mcp-logo-light.png" alt="<?php echo e( $brand ); ?>" width="148" height="50">
			<img class="brand__logo brand__logo--dark" src="assets/img/tst-mcp-logo-dark.png" alt="<?php echo e( $brand ); ?>" width="148" height="50">
		</a>
		<nav class="nav__links" id="nav-links" aria-label="Main">
			<?php foreach ( $nav as $key => $item ) : ?>
				<?php if ( 'home' === $key ) { continue; } ?>
				<a href="<?php echo e( $item[0] ); ?>"<?php echo $key === $active ? ' aria-current="page"' : ''; ?>><?php echo e( $item[1] ); ?></a>
			<?php endforeach; ?>
			<a class="btn btn--primary nav__cta-mobile" href="pricing.php">Get TST MCP</a>
		</nav>
		<div class="nav__actions">
			<button class="theme-toggle" type="button" id="theme-toggle" aria-label="Switch light / dark theme" title="Switch light / dark theme">
				<svg class="icon-sun" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="12" cy="12" r="4.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 2v2.5M12 19.5V22M4.2 4.2l1.8 1.8M18 18l1.8 1.8M2 12h2.5M19.5 12H22M4.2 19.8 6 18M18 6l1.8-1.8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
				<svg class="icon-moon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
			</button>
			<a class="btn btn--primary btn--sm nav__cta" href="pricing.php">Get TST MCP <span class="btn__arrow" aria-hidden="true">&rarr;</span></a>
			<button class="nav__burger" type="button" id="nav-burger" aria-label="Open menu" aria-expanded="false" aria-controls="nav-links"><span></span><span></span><span></span></button>
		</div>
	</div>
</header>
<main id="main">
	<?php
}

function page_footer(): void {
	$year = gmdate( 'Y' );
	?>
</main>
<footer class="footer">
	<div class="wrap footer__grid">
		<div class="footer__brand">
			<a class="brand" href="index.php">
				<img class="brand__logo brand__logo--light" src="assets/img/tst-mcp-logo-light.png" alt="<?php echo e( cfg( 'brand' ) ); ?>" width="148" height="50">
				<img class="brand__logo brand__logo--dark" src="assets/img/tst-mcp-logo-dark.png" alt="<?php echo e( cfg( 'brand' ) ); ?>" width="148" height="50">
			</a>
			<p>Let your AI build Elementor pages and handle WordPress SEO, safely, with every change undoable.</p>
		</div>
		<div>
			<h3>Product</h3>
			<ul>
				<li><a href="index.php#features">Features</a></li>
				<li><a href="index.php#how">How it works</a></li>
				<li><a href="pricing.php">Pricing</a></li>
				<li><a href="index.php#faq">FAQ</a></li>
			</ul>
		</div>
		<div>
			<h3>Get in touch</h3>
			<ul>
				<li><a href="contact.php">Contact us</a></li>
				<li><a href="<?php echo e( whatsapp_link( 'Hi! I have a question about TST MCP.' ) ); ?>" target="_blank" rel="noopener">WhatsApp</a></li>
				<li><a href="mailto:<?php echo e( cfg( 'admin_email' ) ); ?>"><?php echo e( cfg( 'admin_email' ) ); ?></a></li>
			</ul>
		</div>
		<div class="footer__parent">
			<h3>A product of</h3>
			<a href="<?php echo e( cfg( 'parent_url' ) ); ?>" target="_blank" rel="noopener" class="parent-logo" aria-label="<?php echo e( cfg( 'parent_name' ) ); ?>">
				<img class="parent-logo--light" src="assets/img/tricky-soft-tech-on-light.png" alt="<?php echo e( cfg( 'parent_name' ) ); ?>" width="180" height="65" loading="lazy">
				<img class="parent-logo--dark" src="assets/img/tricky-soft-tech-on-dark.png" alt="<?php echo e( cfg( 'parent_name' ) ); ?>" width="180" height="65" loading="lazy">
			</a>
		</div>
	</div>
	<div class="wrap footer__bottom">
		<span>&copy; <?php echo e( $year ); ?> <?php echo e( cfg( 'parent_name' ) ); ?>. All rights reserved.</span>
		<span>Payments are confirmed manually. Licenses are usually active within <?php echo e( cfg( 'payments' )['activation_time'] ?? 'a few hours' ); ?>.</span>
	</div>
</footer>
<script src="assets/js/site.js?v=1" defer></script>
</body>
</html>
	<?php
}

/** Error box for forms. */
function form_errors( array $errors ): void {
	if ( ! $errors ) {
		return;
	}
	echo '<div class="alert alert--error" role="alert"><strong>Please fix the following:</strong><ul>';
	foreach ( $errors as $error ) {
		echo '<li>' . e( $error ) . '</li>';
	}
	echo '</ul></div>';
}

/** A screenshot frame: the real image when assets/img/screenshots/<name>.(png|jpg|webp) exists, else a placeholder. */
function screenshot( string $name, string $label ): void {
	foreach ( array( 'webp', 'png', 'jpg' ) as $ext ) {
		$path = 'assets/img/screenshots/' . $name . '.' . $ext;
		if ( is_file( TST_ROOT . '/' . $path ) ) {
			echo '<figure class="shot"><div class="shot__bar"><i></i><i></i><i></i></div><img src="' . e( $path ) . '" alt="' . e( $label ) . '" loading="lazy"></figure>';
			return;
		}
	}
	echo '<figure class="shot shot--placeholder"><div class="shot__bar"><i></i><i></i><i></i></div>'
		. '<div class="shot__ph"><svg viewBox="0 0 24 24" width="34" height="34" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="9" cy="10" r="2" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="m4 18 5-5 4 4 3-3 4 4" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>'
		. '<strong>' . e( $label ) . '</strong><span>Screenshot: assets/img/screenshots/' . e( $name ) . '.png</span></div></figure>';
}

/** One pricing card. */
function plan_card( string $id, bool $popular = false ): void {
	$p = plan( $id );
	if ( ! $p ) {
		return;
	}
	$d      = plan_details( $id );
	$custom = 'custom' === $id;
	?>
	<article class="plan<?php echo $popular ? ' plan--popular' : ''; ?>" id="plan-<?php echo e( $id ); ?>">
		<?php if ( $popular ) : ?><span class="plan__badge">Most popular</span><?php endif; ?>
		<h3><?php echo e( $p['name'] ); ?></h3>
		<div class="plan__sites"><?php echo e( $p['sites'] ); ?></div>
		<div class="plan__price"><?php echo e( $p['price'] ); ?> <?php if ( '' !== (string) $p['period'] ) : ?><small><?php echo e( $p['period'] ); ?></small><?php endif; ?></div>
		<div class="plan__usd"><?php echo '' !== (string) $p['usd'] ? 'about ' . e( $p['usd'] ) : ''; ?></div>
		<?php if ( ! empty( $p['price_year'] ) ) : ?>
			<div class="plan__year">or <?php echo e( $p['price_year'] ); ?> / year<?php echo ! empty( $p['usd_year'] ) ? ' <small>(about ' . e( $p['usd_year'] ) . ')</small>' : ''; ?></div>
		<?php endif; ?>
		<p class="plan__desc"><?php echo e( $d['desc'] ); ?></p>
		<ul>
			<?php foreach ( $d['plus'] as $line ) : ?><li class="plan__plus"><?php echo e( $line ); ?></li><?php endforeach; ?>
			<?php foreach ( $d['features'] as $line ) : ?><li><?php echo e( $line ); ?></li><?php endforeach; ?>
		</ul>
		<?php if ( $custom ) : ?>
			<a class="btn btn--secondary btn--block" href="contact.php?plan=custom">Contact us <span class="btn__arrow" aria-hidden="true">&rarr;</span></a>
		<?php else : ?>
			<a class="btn <?php echo $popular ? 'btn--primary' : 'btn--secondary'; ?> btn--block" href="order.php?plan=<?php echo e( rawurlencode( $id ) ); ?>">Order <?php echo e( $p['name'] ); ?> <span class="btn__arrow" aria-hidden="true">&rarr;</span></a>
		<?php endif; ?>
	</article>
	<?php
}

/** Small inline SVG icons. */
function icon( string $name ): string {
	$paths = array(
		'layout'  => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
		'search'  => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		'code'    => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 4l-4 16"/>',
		'undo'    => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
		'image'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m4 18 5-5 4 4 3-3 4 4"/>',
		'plug'    => '<path d="M9 2v6M15 2v6M6 8h12v4a6 6 0 0 1-12 0zM12 18v4"/>',
		'shield'  => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
		'chat'    => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
		'tag'     => '<path d="M20 12 12 20l-9-9V3h8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
		'bolt'    => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
		'check'   => '<path d="m5 12 5 5 9-10"/>',
		'upload'  => '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
	);
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
}

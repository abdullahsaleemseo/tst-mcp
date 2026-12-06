<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$act  = (string) ( cfg( 'payments' )['activation_time'] ?? 'a few hours' );
$rows = array(
	// Feature => [basic, standard, premium, custom]
	'Number of sites'                              => array( plan( 'basic' )['sites'] ?? '1', plan( 'standard' )['sites'] ?? '5', plan( 'premium' )['sites'] ?? '25', 'Any' ),
	'AI builds Elementor pages'                    => array( 1, 1, 1, 1 ),
	'Yoast SEO and Rank Math'                      => array( 1, 1, 1, 1 ),
	'Schema markup'                                => array( 1, 1, 1, 1 ),
	'Posts, pages, menus, media'                   => array( 1, 1, 1, 1 ),
	'History and one-click undo'                   => array( 1, 1, 1, 1 ),
	'Plugin integrations (ACF, Kadence, Astra...)' => array( 0, 1, 1, 1 ),
	'Block packs (Gutenberg)'                      => array( 0, 1, 1, 1 ),
	'SEO, accessibility and performance audits'    => array( 0, 1, 1, 1 ),
	'Backups, plugins, themes, users'              => array( 0, 1, 1, 1 ),
	'Security scan and hardening'                  => array( 0, 1, 1, 1 ),
	'Custom CSS, JS and code snippets'             => array( 0, 0, 1, 1 ),
	'Files, database and WP-CLI tools'             => array( 0, 0, 1, 1 ),
	'White label (your brand on the plugin)'       => array( 0, 0, 1, 1 ),
);

// --- Structured data: product with per-plan offers + breadcrumb ---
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
		'@type'         => 'Offer',
		'name'          => ( $p['name'] ?? ucfirst( (string) $slug ) ) . ' plan',
		'description'   => trim( (string) ( $p['sites'] ?? '' ) ),
		'price'         => $num,
		'priceCurrency' => 'PKR',
		'url'           => site_url( 'order.php?plan=' . rawurlencode( (string) $slug ) ),
		'availability'  => 'https://schema.org/InStock',
	);
}
$pricing_schema = array(
	'@type'       => 'Product',
	'@id'         => site_url( 'pricing.php' ) . '#product',
	'name'        => cfg( 'brand' ),
	'description' => 'TST MCP license plans in PKR: Basic (1 site), Standard (5 sites), Premium (25 sites with white label) and Custom.',
	'brand'       => array( '@type' => 'Brand', 'name' => cfg( 'brand_full' ) ),
	'url'         => site_url( 'pricing.php' ),
);
if ( $prices ) {
	$pricing_schema['offers'] = array(
		'@type'         => 'AggregateOffer',
		'priceCurrency' => 'PKR',
		'lowPrice'      => (string) min( $prices ),
		'highPrice'     => (string) max( $prices ),
		'offerCount'    => (string) count( $plan_offers ),
		'offers'        => $plan_offers,
	);
}
$pricing_breadcrumb = array(
	'@type'           => 'BreadcrumbList',
	'itemListElement' => array(
		array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => site_url() . '/' ),
		array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Pricing', 'item' => site_url( 'pricing.php' ) ),
	),
);
page_header(
	'WordPress MCP Server Pricing',
	'TST MCP WordPress MCP server plans in PKR: Basic (1 site), Standard (5 sites), Premium (25 sites + white label) and Custom. Monthly or yearly billing, pay by JazzCash, Easypaisa or Payoneer.',
	'pricing',
	array( 'canonical' => 'pricing.php', 'schema' => array( $pricing_schema, $pricing_breadcrumb ) )
);
?>

<section class="page-head">
	<div class="orbs" aria-hidden="true"><span class="orb orb--1"></span><span class="orb orb--2"></span></div>
	<div class="wrap" style="text-align:center">
		<span class="eyebrow">Pricing</span>
		<h1>Pick the plan that <span class="accent-text">fits your sites</span></h1>
		<p style="margin:0 auto">TST MCP WordPress MCP server licenses in Pakistani Rupees — monthly or yearly. Order online, pay manually, and get your license key within <?php echo e( $act ); ?>.</p>
	</div>
</section>

<section class="section" style="padding-top:40px">
	<div class="wrap">
		<div class="pricing">
			<?php plan_card( 'basic' ); plan_card( 'standard', true ); plan_card( 'premium' ); plan_card( 'custom' ); ?>
		</div>
		<p class="pricing-note"><?php echo e( cfg( 'currency_note' ) ); ?></p>
		<div class="pay-methods">
			<span class="chip"><span class="pay-logo pay-logo--jazz" aria-hidden="true">J</span> JazzCash</span>
			<span class="chip"><span class="pay-logo pay-logo--easy" aria-hidden="true">E</span> Easypaisa</span>
			<span class="chip"><span class="pay-logo pay-logo--payo" aria-hidden="true">P</span> Payoneer (international)</span>
		</div>
	</div>
</section>

<section class="section section--alt" id="compare">
	<div class="wrap">
		<div class="section__head">
			<span class="eyebrow">Compare</span>
			<h2>Everything in each plan</h2>
		</div>
		<div class="compare-wrap">
			<table class="compare">
				<thead><tr><th scope="col">Feature</th><th scope="col">Basic</th><th scope="col">Standard</th><th scope="col">Premium</th><th scope="col">Custom</th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $label => $cells ) : ?>
					<tr>
						<th scope="row" style="font-weight:500;text-align:left"><?php echo e( $label ); ?></th>
						<?php foreach ( $cells as $cell ) : ?>
							<?php if ( is_int( $cell ) ) : ?>
								<td class="<?php echo $cell ? 'y' : 'n'; ?>"><?php echo $cell ? '&check;<span class="hp"> included</span>' : '&ndash;<span class="hp"> not included</span>'; ?></td>
							<?php else : ?>
								<td><?php echo e( $cell ); ?></td>
							<?php endif; ?>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</section>

<section class="section">
	<div class="wrap">
		<div class="section__head">
			<span class="eyebrow">Ordering</span>
			<h2>How ordering works</h2>
		</div>
		<div class="steps">
			<div class="step"><span class="step__n">01</span><h3>Fill the order form</h3><p>Your name, email, plan and country. It takes a minute.</p></div>
			<div class="step"><span class="step__n">02</span><h3>Pay manually</h3><p>JazzCash / Easypaisa in Pakistan, Payoneer from anywhere else.</p></div>
			<div class="step"><span class="step__n">03</span><h3>Send the proof</h3><p>Upload the screenshot on the payment page, or send it on WhatsApp or email.</p></div>
			<div class="step"><span class="step__n">04</span><h3>Get your key</h3><p>Your license key arrives by email, usually within <?php echo e( $act ); ?>.</p></div>
		</div>
		<p class="pricing-note">Need more than 25 sites, a reseller deal or something special? <a href="contact.php?plan=custom">Contact us for a Custom plan</a>.</p>
	</div>
</section>

<?php
page_footer();

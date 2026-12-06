<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
start_session();

$topics = array(
	'custom'  => 'Custom plan (more sites / reseller)',
	'presale' => 'Question before buying',
	'support' => 'Help with my license or plugin',
	'other'   => 'Something else',
);
$sizes  = array( '', 'Up to 25 sites', '25 to 50 sites', '50 to 100 sites', 'More than 100 sites', 'Not sure yet' );

$errors = array();
$v      = array(
	'name'    => '',
	'email'   => '',
	'country' => '',
	'topic'   => isset( $_GET['plan'] ) && 'custom' === $_GET['plan'] ? 'custom' : 'presale',
	'sites'   => '',
	'company' => '',
	'phone'   => '',
	'message' => '',
);

if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
	$v['name']    = clean_line( post( 'name' ), 80 );
	$v['email']   = strtolower( clean_line( post( 'email' ), 120 ) );
	$v['country'] = clean_line( post( 'country' ), 60 );
	$v['topic']   = clean_line( post( 'topic' ), 20 );
	$v['sites']   = clean_line( post( 'sites' ), 40 );
	$v['company'] = clean_line( post( 'company' ), 120 );
	$v['phone']   = clean_line( post( 'phone' ), 30 );
	$v['message'] = clean_text( post( 'message' ), 3000 );

	if ( mb_strlen( $v['name'] ) < 2 ) {
		$errors['name'] = 'Please enter your name.';
	}
	if ( ! valid_email( $v['email'] ) ) {
		$errors['email'] = 'Please enter a valid email address.';
	}
	if ( ! in_array( $v['country'], countries(), true ) ) {
		$errors['country'] = 'Please choose your country.';
	}
	if ( ! isset( $topics[ $v['topic'] ] ) ) {
		$errors['topic'] = 'Please choose what your message is about.';
	}
	if ( ! in_array( $v['sites'], $sizes, true ) ) {
		$v['sites'] = '';
	}
	if ( '' !== $v['phone'] && ! preg_match( '/^\+?[0-9 ()-]{7,20}$/', $v['phone'] ) ) {
		$errors['phone'] = 'Please enter a valid phone number, e.g. +92 300 1234567.';
	}
	if ( mb_strlen( $v['message'] ) < 10 ) {
		$errors['message'] = 'Please write a short message (at least 10 characters).';
	} elseif ( preg_match_all( '#https?://#i', $v['message'] ) > 3 ) {
		$errors['message'] = 'Please include fewer links in your message.';
	}

	if ( ! $errors ) {
		$spam = spam_check( 'contact' );
		if ( '' !== $spam ) {
			$errors['form'] = $spam;
		}
	}

	if ( ! $errors ) {
		$rows = array(
			'Topic'    => $topics[ $v['topic'] ],
			'Name'     => $v['name'],
			'Email'    => $v['email'],
			'Country'  => $v['country'],
			'Sites'    => '' !== $v['sites'] ? $v['sites'] : '-',
			'Company'  => '' !== $v['company'] ? $v['company'] : '-',
			'Phone'    => '' !== $v['phone'] ? $v['phone'] : '-',
		);
		$text = 'New message: ' . $topics[ $v['topic'] ] . "\n\n";
		foreach ( $rows as $label => $value ) {
			$text .= $label . ': ' . $value . "\n";
		}
		$text .= "\nMessage:\n" . $v['message'] . "\n\nIP: " . client_ip() . "\n";

		site_log( 'contact', $v['topic'] . ' ' . $v['email'] . ' ' . client_ip() );
		send_mail(
			(string) cfg( 'admin_email' ),
			( 'custom' === $v['topic'] ? 'Custom plan request' : 'Contact' ) . ': ' . $v['name'],
			$text,
			email_html( 'custom' === $v['topic'] ? 'Custom plan request' : 'New message', $rows + array( 'Message' => $v['message'] ) ),
			$v['email']
		);
		redirect( 'thank-you.php?type=contact' );
	}
}

$is_custom = 'custom' === $v['topic'];

$contact_schema = array(
	'@type'       => 'ContactPage',
	'@id'         => site_url( 'contact.php' ) . '#contactpage',
	'url'         => site_url( 'contact.php' ),
	'name'        => 'Contact TST MCP',
	'description' => 'Contact the TST MCP team about Custom plans, pre-sales questions and license help.',
	'about'       => array( '@id' => site_url() . '/#organization' ),
);
$contact_breadcrumb = array(
	'@type'           => 'BreadcrumbList',
	'itemListElement' => array(
		array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => site_url() . '/' ),
		array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Contact', 'item' => site_url( 'contact.php' ) ),
	),
);
page_header(
	$is_custom ? 'Custom plan' : 'Contact us',
	'Contact the TST MCP team about the WordPress MCP server: Custom plans, questions before buying, and license help. Reply by email or WhatsApp.',
	'contact',
	array( 'canonical' => 'contact.php', 'schema' => array( $contact_schema, $contact_breadcrumb ) )
);
?>

<section class="page-head">
	<div class="orbs" aria-hidden="true"><span class="orb orb--2"></span><span class="orb orb--3"></span></div>
	<div class="wrap">
		<span class="eyebrow"><?php echo $is_custom ? 'Custom plan' : 'Contact'; ?></span>
		<h1><?php echo $is_custom ? 'Let&rsquo;s build <span class="accent-text">your plan</span>' : 'Talk to <span class="accent-text">our team</span>'; ?></h1>
		<p><?php echo $is_custom ? 'Need more than 25 sites, a reseller deal or special terms? Tell us what you need and we will send you a quote.' : 'Questions about plans, payments or your license? Send us a message and we will reply by email.'; ?></p>
	</div>
</section>

<div class="wrap form-layout">
	<div class="panel">
		<h2>Send us a message</h2>
		<p>We usually reply within one working day.</p>
		<?php
		if ( isset( $errors['form'] ) ) {
			echo '<div class="alert alert--error" role="alert">' . e( $errors['form'] ) . '</div>';
		} elseif ( $errors ) {
			form_errors( array_values( $errors ) );
		}
		?>
		<form class="form" method="post" action="contact.php" data-validate>
			<?php echo form_guard_fields( 'contact' ); ?>

			<div class="form__row">
				<div class="field<?php echo isset( $errors['name'] ) ? ' has-error' : ''; ?>">
					<label for="name">Full name</label>
					<input class="input" id="name" name="name" type="text" required minlength="2" maxlength="80" autocomplete="name" data-label="Your name" value="<?php echo e( $v['name'] ); ?>">
				</div>
				<div class="field<?php echo isset( $errors['email'] ) ? ' has-error' : ''; ?>">
					<label for="email">Email</label>
					<input class="input" id="email" name="email" type="email" required maxlength="120" autocomplete="email" data-label="Email" value="<?php echo e( $v['email'] ); ?>">
				</div>
			</div>

			<div class="form__row">
				<div class="field<?php echo isset( $errors['topic'] ) ? ' has-error' : ''; ?>">
					<label for="topic">About</label>
					<select class="input" id="topic" name="topic" required data-label="Topic">
						<?php foreach ( $topics as $key => $label ) : ?>
							<option value="<?php echo e( $key ); ?>"<?php echo $v['topic'] === $key ? ' selected' : ''; ?>><?php echo e( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="field<?php echo isset( $errors['country'] ) ? ' has-error' : ''; ?>">
					<label for="country">Country</label>
					<select class="input" id="country" name="country" required data-label="Country" autocomplete="country-name">
						<option value="">Choose your country</option>
						<?php foreach ( countries() as $c ) : ?>
							<option value="<?php echo e( $c ); ?>"<?php echo $v['country'] === $c ? ' selected' : ''; ?>><?php echo e( $c ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="form__row">
				<div class="field">
					<label for="sites">How many sites? <span class="opt">(optional)</span></label>
					<select class="input" id="sites" name="sites">
						<?php foreach ( $sizes as $size ) : ?>
							<option value="<?php echo e( $size ); ?>"<?php echo $v['sites'] === $size ? ' selected' : ''; ?>><?php echo '' === $size ? 'Choose' : e( $size ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="field<?php echo isset( $errors['phone'] ) ? ' has-error' : ''; ?>">
					<label for="phone">WhatsApp / phone <span class="opt">(optional)</span></label>
					<input class="input" id="phone" name="phone" type="tel" maxlength="30" autocomplete="tel" placeholder="+92 300 1234567" pattern="\+?[0-9 ()\-]{7,20}" data-pattern-msg="Please enter a valid phone number, e.g. +92 300 1234567." value="<?php echo e( $v['phone'] ); ?>">
				</div>
			</div>

			<div class="field">
				<label for="company">Company / agency <span class="opt">(optional)</span></label>
				<input class="input" id="company" name="company" type="text" maxlength="120" autocomplete="organization" value="<?php echo e( $v['company'] ); ?>">
			</div>

			<div class="field<?php echo isset( $errors['message'] ) ? ' has-error' : ''; ?>">
				<label for="message">Message</label>
				<textarea class="input" id="message" name="message" required minlength="10" maxlength="3000" rows="6" data-label="Your message" placeholder="<?php echo $is_custom ? 'How many sites, which features, and anything else we should know.' : 'How can we help?'; ?>"><?php echo e( $v['message'] ); ?></textarea>
			</div>

			<button class="btn btn--primary btn--lg btn--block" type="submit">Send message <span class="btn__arrow" aria-hidden="true">&rarr;</span></button>
		</form>
	</div>

	<aside class="panel">
		<h2>Other ways to reach us</h2>
		<ul class="summary">
			<li>WhatsApp <strong><a href="<?php echo e( whatsapp_link( 'Hi! I have a question about TST MCP.' ) ); ?>" target="_blank" rel="noopener">Chat now</a></strong></li>
			<li>Email <strong><a href="mailto:<?php echo e( cfg( 'admin_email' ) ); ?>"><?php echo e( cfg( 'admin_email' ) ); ?></a></strong></li>
		</ul>
		<h2 style="margin-top:26px">The Custom plan</h2>
		<ul class="checks">
			<?php foreach ( plan_details( 'custom' )['features'] as $line ) : ?><li><?php echo e( $line ); ?></li><?php endforeach; ?>
			<li>Everything in Premium, including white label</li>
		</ul>
	</aside>
</div>

<?php
page_footer();

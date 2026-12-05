<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
start_session();

$plans  = orderable_plans();
$errors = array();
$v      = array(
	'name'     => '',
	'email'    => '',
	'plan'     => isset( $_GET['plan'] ) && is_string( $_GET['plan'] ) && isset( $plans[ $_GET['plan'] ] ) ? $_GET['plan'] : 'standard',
	'billing'  => ( isset( $_GET['billing'] ) && 'monthly' === $_GET['billing'] ) ? 'monthly' : 'yearly',
	'country'  => '',
	'whatsapp' => '',
	'website'  => '',
	'notes'    => '',
);
if ( isset( $_GET['plan'] ) && 'custom' === $_GET['plan'] ) {
	redirect( 'contact.php?plan=custom' );
}

if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
	$v['name']     = clean_line( post( 'name' ), 80 );
	$v['email']    = strtolower( clean_line( post( 'email' ), 120 ) );
	$v['plan']     = clean_line( post( 'plan' ), 20 );
	$v['country']  = clean_line( post( 'country' ), 60 );
	$v['whatsapp'] = clean_line( post( 'whatsapp' ), 30 );
	$v['website']  = clean_line( post( 'website' ), 200 );
	$v['notes']    = clean_text( post( 'notes' ), 1000 );
	$v['billing']  = ( 'monthly' === post( 'billing' ) ) ? 'monthly' : 'yearly';

	if ( mb_strlen( $v['name'] ) < 2 ) {
		$errors['name'] = 'Please enter your name.';
	}
	if ( ! valid_email( $v['email'] ) ) {
		$errors['email'] = 'Please enter a valid email address.';
	}
	if ( ! isset( $plans[ $v['plan'] ] ) ) {
		$errors['plan'] = 'Please choose a plan.';
	}
	if ( ! in_array( $v['country'], countries(), true ) ) {
		$errors['country'] = 'Please choose your country.';
	}
	if ( '' !== $v['whatsapp'] && ! preg_match( '/^\+?[0-9 ()-]{7,20}$/', $v['whatsapp'] ) ) {
		$errors['whatsapp'] = 'Please enter a valid phone number, e.g. +92 300 1234567.';
	}

	if ( ! $errors ) {
		$spam = spam_check( 'order' );
		if ( '' !== $spam ) {
			$errors['form'] = $spam;
		}
	}

	if ( ! $errors ) {
		$plan  = plan( $v['plan'] );
		$order = array(
			'id'         => new_order_id(),
			'status'     => 'awaiting_payment',
			'created_at' => gmdate( 'c' ),
			'name'       => $v['name'],
			'email'      => $v['email'],
			'plan'       => $v['plan'],
			'plan_name'  => $plan['name'],
			'sites'      => $plan['sites'],
			'billing'    => $v['billing'],
			'amount'     => ( 'yearly' === $v['billing'] && ! empty( $plan['price_year'] ) )
				? trim( $plan['price_year'] . ' / year' )
				: trim( $plan['price'] . ' ' . $plan['period'] ),
			'country'    => $v['country'],
			'method'     => is_pakistan( $v['country'] ) ? 'JazzCash / Easypaisa' : 'Payoneer',
			'whatsapp'   => $v['whatsapp'],
			'website'    => $v['website'],
			'notes'      => $v['notes'],
			'ip'         => client_ip(),
		);
		if ( ! order_save( $order ) ) {
			site_log( 'orders', 'SAVE FAILED ' . $order['id'] );
		}
		// Also kept in the session, so the payment page works even if the disk write failed.
		$_SESSION['orders'][ $order['id'] ] = $order;

		$pay_url = site_url( order_url( $order['id'] ) );
		$rows    = array(
			'Order ID' => $order['id'],
			'Plan'     => $order['plan_name'] . ' (' . $order['sites'] . ')',
			'Amount'   => $order['amount'],
			'Name'     => $order['name'],
			'Email'    => $order['email'],
			'Country'  => $order['country'],
			'Pays via' => $order['method'],
			'WhatsApp' => '' !== $order['whatsapp'] ? $order['whatsapp'] : '-',
			'Website'  => '' !== $order['website'] ? $order['website'] : '-',
			'Notes'    => '' !== $order['notes'] ? $order['notes'] : '-',
		);
		$text = "New order\n\n";
		foreach ( $rows as $label => $value ) {
			$text .= $label . ': ' . $value . "\n";
		}
		$text .= "\nPayment page: " . $pay_url . "\nIP: " . $order['ip'] . "\n";

		send_mail(
			(string) cfg( 'admin_email' ),
			'New order ' . $order['id'] . ': ' . $order['plan_name'] . ' - ' . $order['name'],
			$text,
			email_html( 'New order', $rows + array( 'Payment page' => $pay_url ), array( 'A new order is waiting for payment. You will get another email when the customer uploads a payment screenshot.' ) ),
			$order['email']
		);

		if ( cfg( 'send_customer_copy', true ) ) {
			$intro = 'Thank you for ordering ' . cfg( 'brand' ) . '! To finish, please pay ' . $order['amount'] . ' and send us the payment screenshot. The payment details are on this page: ' . $pay_url;
			send_mail(
				$order['email'],
				'Your ' . cfg( 'brand' ) . ' order ' . $order['id'],
				$intro . "\n\nOrder ID: " . $order['id'] . "\nPlan: " . $order['plan_name'] . "\nAmount: " . $order['amount'] . "\n\nYour license is usually active within " . ( cfg( 'payments' )['activation_time'] ?? 'a few hours' ) . " after we receive your payment.\n\n" . cfg( 'brand_full' ) . "\n" . cfg( 'site_url' ),
				email_html(
					'Your order ' . $order['id'],
					array( 'Order ID' => $order['id'], 'Plan' => $order['plan_name'] . ' (' . $order['sites'] . ')', 'Amount' => $order['amount'], 'Pay via' => $order['method'], 'Payment details' => $pay_url ),
					array( 'Hi ' . $order['name'] . ',', 'Thank you for ordering ' . cfg( 'brand' ) . '! To finish, please pay the amount below and send us the payment screenshot from the payment page, on WhatsApp or by replying to this email.', 'Your license is usually active within ' . ( cfg( 'payments' )['activation_time'] ?? 'a few hours' ) . ' after we receive your payment.' )
				),
				(string) cfg( 'admin_email' )
			);
		}

		redirect( order_url( $order['id'] ) . '&new=1' );
	}
}

page_header( 'Order', 'Order a TST MCP license: choose your plan and get payment instructions.', 'pricing' );
?>

<section class="page-head">
	<div class="orbs" aria-hidden="true"><span class="orb orb--1"></span><span class="orb orb--2"></span></div>
	<div class="wrap">
		<span class="eyebrow">Step 1 of 2 &middot; Order</span>
		<h1>Order <span class="accent-text"><?php echo e( cfg( 'brand' ) ); ?></span></h1>
		<p>Fill in your details. On the next page you get the payment instructions for your country.</p>
	</div>
</section>

<div class="wrap form-layout">
	<div class="panel">
		<h2>Your details</h2>
		<p>Fields marked optional can be left empty.</p>
		<?php
		if ( isset( $errors['form'] ) ) {
			echo '<div class="alert alert--error" role="alert">' . e( $errors['form'] ) . '</div>';
		} elseif ( $errors ) {
			form_errors( array_values( $errors ) );
		}
		?>
		<form class="form" method="post" action="order.php" data-validate>
			<?php echo form_guard_fields( 'order' ); ?>

			<div class="field<?php echo isset( $errors['plan'] ) ? ' has-error' : ''; ?>">
				<label id="plan-label">Plan</label>
				<div class="plan-pick" role="radiogroup" aria-labelledby="plan-label">
					<?php foreach ( $plans as $id => $p ) : ?>
						<label>
							<input type="radio" name="plan" value="<?php echo e( $id ); ?>" required<?php echo $v['plan'] === $id ? ' checked' : ''; ?>>
							<span><?php echo e( $p['name'] ); ?><small><?php echo e( $p['sites'] ); ?> &middot; <?php echo e( $p['price'] ); ?></small></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="field__hint">Need more sites? <a href="contact.php?plan=custom">Ask for a Custom plan</a>.</div>
			</div>

			<div class="field">
				<label id="billing-label">Billing</label>
				<div class="plan-pick" role="radiogroup" aria-labelledby="billing-label">
					<label>
						<input type="radio" name="billing" value="yearly"<?php echo 'monthly' !== $v['billing'] ? ' checked' : ''; ?>>
						<span>Yearly<small>Save ~2 months vs monthly</small></span>
					</label>
					<label>
						<input type="radio" name="billing" value="monthly"<?php echo 'monthly' === $v['billing'] ? ' checked' : ''; ?>>
						<span>Monthly<small>Billed every month</small></span>
					</label>
				</div>
			</div>

			<div class="form__row">
				<div class="field<?php echo isset( $errors['name'] ) ? ' has-error' : ''; ?>">
					<label for="name">Full name</label>
					<input class="input" id="name" name="name" type="text" required minlength="2" maxlength="80" autocomplete="name" data-label="Your name" value="<?php echo e( $v['name'] ); ?>">
					<?php if ( isset( $errors['name'] ) ) : ?><div class="field__error"><?php echo e( $errors['name'] ); ?></div><?php endif; ?>
				</div>
				<div class="field<?php echo isset( $errors['email'] ) ? ' has-error' : ''; ?>">
					<label for="email">Email</label>
					<input class="input" id="email" name="email" type="email" required maxlength="120" autocomplete="email" data-label="Email" value="<?php echo e( $v['email'] ); ?>">
					<?php if ( isset( $errors['email'] ) ) : ?><div class="field__error"><?php echo e( $errors['email'] ); ?></div><?php endif; ?>
				</div>
			</div>

			<div class="form__row">
				<div class="field<?php echo isset( $errors['country'] ) ? ' has-error' : ''; ?>">
					<label for="country">Country</label>
					<select class="input" id="country" name="country" required data-label="Country" autocomplete="country-name">
						<option value="">Choose your country</option>
						<?php foreach ( countries() as $c ) : ?>
							<option value="<?php echo e( $c ); ?>"<?php echo $v['country'] === $c ? ' selected' : ''; ?>><?php echo e( $c ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( isset( $errors['country'] ) ) : ?><div class="field__error"><?php echo e( $errors['country'] ); ?></div><?php endif; ?>
				</div>
				<div class="field<?php echo isset( $errors['whatsapp'] ) ? ' has-error' : ''; ?>">
					<label for="whatsapp">WhatsApp number <span class="opt">(optional)</span></label>
					<input class="input" id="whatsapp" name="whatsapp" type="tel" maxlength="30" autocomplete="tel" placeholder="+92 300 1234567" pattern="\+?[0-9 ()\-]{7,20}" data-pattern-msg="Please enter a valid phone number, e.g. +92 300 1234567." value="<?php echo e( $v['whatsapp'] ); ?>">
					<?php if ( isset( $errors['whatsapp'] ) ) : ?><div class="field__error"><?php echo e( $errors['whatsapp'] ); ?></div><?php endif; ?>
				</div>
			</div>

			<div class="field">
				<label for="website">Website address <span class="opt">(optional)</span></label>
				<input class="input" id="website" name="website" type="text" maxlength="200" placeholder="yoursite.com" value="<?php echo e( $v['website'] ); ?>">
			</div>

			<div class="field">
				<label for="notes">Notes <span class="opt">(optional)</span></label>
				<textarea class="input" id="notes" name="notes" maxlength="1000" rows="3" placeholder="Anything we should know?"><?php echo e( $v['notes'] ); ?></textarea>
			</div>

			<button class="btn btn--primary btn--lg btn--block" type="submit">Continue to payment <span class="btn__arrow" aria-hidden="true">&rarr;</span></button>
			<p class="field__hint" style="text-align:center">No payment is taken on this site. You pay manually on the next step.</p>
		</form>
	</div>

	<aside class="panel">
		<h2>What happens next</h2>
		<ol class="steps-list">
			<li><strong>Payment details.</strong> You see the JazzCash / Easypaisa number (Pakistan) or our Payoneer email (international).</li>
			<li><strong>Pay and send proof.</strong> Upload the screenshot on the next page, or send it on WhatsApp or email.</li>
			<li><strong>License by email.</strong> We confirm the payment and email your license key, usually within <?php echo e( cfg( 'payments' )['activation_time'] ?? 'a few hours' ); ?>.</li>
		</ol>
		<div class="alert alert--info" style="margin-top:22px">Questions first? <a href="<?php echo e( whatsapp_link( 'Hi! I have a question before ordering TST MCP.' ) ); ?>" target="_blank" rel="noopener">Chat with us on WhatsApp</a>.</div>
	</aside>
</div>

<?php
page_footer();

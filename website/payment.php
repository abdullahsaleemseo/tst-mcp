<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
start_session();

$id  = clean_line( (string) ( $_REQUEST['order'] ?? '' ), 20 );
$key = clean_line( (string) ( $_REQUEST['key'] ?? '' ), 64 );

$order = null;
if ( valid_order_id( $id ) && hash_equals( order_key( $id ), $key ) ) {
	$order = order_load( $id );
	if ( null === $order && isset( $_SESSION['orders'][ $id ] ) && is_array( $_SESSION['orders'][ $id ] ) ) {
		$order = $_SESSION['orders'][ $id ];
	}
}

if ( null === $order ) {
	http_response_code( 404 );
	page_header( 'Order not found', 'Order not found.' );
	?>
	<div class="wrap thanks">
		<h1>We could not find that order</h1>
		<p>The link may be incomplete. Please open the link from your order email, or contact us with your order ID.</p>
		<div class="hero__ctas">
			<a class="btn btn--primary" href="pricing.php">Place a new order</a>
			<a class="btn btn--secondary" href="<?php echo e( whatsapp_link( 'Hi! I cannot open my TST MCP payment page.' ) ); ?>" target="_blank" rel="noopener">WhatsApp us</a>
		</div>
	</div>
	<?php
	page_footer();
	exit;
}

$pay      = (array) cfg( 'payments' );
$pk       = is_pakistan( (string) $order['country'] );
$max      = (int) cfg( 'max_upload_bytes', 5 * 1024 * 1024 );
$act      = (string) ( $pay['activation_time'] ?? 'a few hours' );
$errors   = array();
$tx       = '';
$wa_text  = 'Hi! I have paid for my TST MCP order ' . $order['id'] . ' (' . $order['plan_name'] . ', ' . $order['amount'] . '). Here is the payment screenshot.';
$allowed  = array(
	'image/jpeg'      => 'jpg',
	'image/png'       => 'png',
	'image/webp'      => 'webp',
	'application/pdf' => 'pdf',
);

if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
	$tx   = clean_line( post( 'transaction' ), 80 );
	$file = $_FILES['proof'] ?? null;

	if ( ! is_array( $file ) || ! isset( $file['error'] ) || is_array( $file['error'] ) || UPLOAD_ERR_NO_FILE === $file['error'] ) {
		$errors[] = 'Please choose your payment screenshot (JPG, PNG, WebP or PDF).';
	} elseif ( in_array( $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || (int) $file['size'] > $max ) {
		$errors[] = 'The file is too large. The limit is ' . round( $max / 1048576 ) . ' MB.';
	} elseif ( UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		$errors[] = 'The upload failed. Please try again, or send the screenshot on WhatsApp.';
	}

	$mime = '';
	if ( ! $errors ) {
		$finfo = new finfo( FILEINFO_MIME_TYPE );
		$mime  = (string) $finfo->file( $file['tmp_name'] );
		if ( ! isset( $allowed[ $mime ] ) ) {
			$errors[] = 'Please upload a JPG, PNG, WebP image or a PDF.';
		} elseif ( 'application/pdf' !== $mime && false === @getimagesize( $file['tmp_name'] ) ) {
			$errors[] = 'That image could not be read. Please upload another screenshot.';
		}
	}

	if ( ! $errors ) {
		$spam = spam_check( 'payment' );
		if ( '' !== $spam ) {
			$errors[] = $spam;
		}
	}

	if ( ! $errors ) {
		$name = $order['id'] . '-' . gmdate( 'His' ) . '-' . bin2hex( random_bytes( 4 ) ) . '.' . $allowed[ $mime ];
		$dest = storage_dir( 'uploads' ) . '/' . $name;
		if ( ! move_uploaded_file( $file['tmp_name'], $dest ) ) {
			$errors[] = 'The upload could not be saved. Please send the screenshot on WhatsApp or email instead.';
			site_log( 'orders', 'UPLOAD MOVE FAILED ' . $order['id'] );
		} else {
			@chmod( $dest, 0640 );
			$order['status']   = 'proof_received';
			$order['proofs'][] = array( 'file' => $name, 'transaction' => $tx, 'at' => gmdate( 'c' ), 'ip' => client_ip() );
			order_save( $order );
			$_SESSION['orders'][ $order['id'] ] = $order;

			$rows = array(
				'Order ID'       => $order['id'],
				'Plan'           => $order['plan_name'] . ' (' . $order['sites'] . ')',
				'Amount'         => $order['amount'],
				'Name'           => $order['name'],
				'Email'          => $order['email'],
				'Country'        => $order['country'],
				'Paid via'       => $order['method'],
				'Transaction ID' => '' !== $tx ? $tx : '-',
				'WhatsApp'       => '' !== (string) ( $order['whatsapp'] ?? '' ) ? $order['whatsapp'] : '-',
				'Saved as'       => 'storage/uploads/' . $name,
			);
			$text = "Payment proof received\n\n";
			foreach ( $rows as $label => $value ) {
				$text .= $label . ': ' . $value . "\n";
			}
			$text .= "\nThe screenshot is attached. Check the payment, then issue the license in the license admin panel.\n";
			send_mail(
				(string) cfg( 'admin_email' ),
				'Payment proof ' . $order['id'] . ': ' . $order['plan_name'] . ' - ' . $order['name'],
				$text,
				email_html( 'Payment proof received', $rows, array( 'The customer uploaded a payment screenshot (attached). Check the payment, then issue the license in the license admin panel.' ) ),
				(string) $order['email'],
				array( array( 'path' => $dest, 'name' => $name, 'type' => $mime ) )
			);
			redirect( 'thank-you.php?type=payment&order=' . rawurlencode( $order['id'] ) . '&key=' . order_key( $order['id'] ) );
		}
	}
}

page_header( 'Payment ' . $order['id'], 'Payment instructions for your TST MCP order.', 'pricing' );
?>

<section class="page-head">
	<div class="orbs" aria-hidden="true"><span class="orb orb--1"></span><span class="orb orb--3"></span></div>
	<div class="wrap">
		<span class="eyebrow">Step 2 of 2 &middot; Payment</span>
		<h1><?php echo isset( $_GET['new'] ) ? 'Order received! Now <span class="accent-text">pay &amp; send proof</span>' : 'Pay for your <span class="accent-text">order</span>'; ?></h1>
		<p>Your order ID: <span class="order-id"><?php echo e( $order['id'] ); ?> <button type="button" class="copy" data-copy="<?php echo e( $order['id'] ); ?>">Copy</button></span></p>
	</div>
</section>

<div class="wrap form-layout">
	<div>
		<div class="panel">
			<?php if ( 'proof_received' === ( $order['status'] ?? '' ) ) : ?>
				<div class="alert alert--ok" style="margin:0 0 18px">We have your payment screenshot. We will check it and email your license key within <?php echo e( $act ); ?>.</div>
			<?php endif; ?>

			<?php if ( $pk ) : ?>
				<h2>Pay with JazzCash or Easypaisa</h2>
				<p>Send <strong><?php echo e( $order['amount'] ); ?></strong> to either account below. Use your order ID <strong><?php echo e( $order['id'] ); ?></strong> as the reference if the app asks for one.</p>
				<div class="pay-grid">
					<div class="pay-card">
						<h3><span class="pay-logo pay-logo--jazz" aria-hidden="true">J</span> JazzCash</h3>
						<div class="num"><span><?php echo e( $pay['jazzcash']['number'] ?? '' ); ?></span><button type="button" class="copy" data-copy="<?php echo e( preg_replace( '/\D+/', '', (string) ( $pay['jazzcash']['number'] ?? '' ) ) ); ?>">Copy</button></div>
						<small><?php echo e( $pay['jazzcash']['title'] ?? '' ); ?></small>
					</div>
					<div class="pay-card">
						<h3><span class="pay-logo pay-logo--easy" aria-hidden="true">E</span> Easypaisa</h3>
						<div class="num"><span><?php echo e( $pay['easypaisa']['number'] ?? '' ); ?></span><button type="button" class="copy" data-copy="<?php echo e( preg_replace( '/\D+/', '', (string) ( $pay['easypaisa']['number'] ?? '' ) ) ); ?>">Copy</button></div>
						<small><?php echo e( $pay['easypaisa']['title'] ?? '' ); ?></small>
					</div>
				</div>
				<ol class="steps-list">
					<li><strong>Pay</strong> <?php echo e( $order['amount'] ); ?> by JazzCash or Easypaisa.</li>
					<li><strong>Take a screenshot</strong> of the successful payment.</li>
					<li><strong>Send the screenshot</strong> on WhatsApp, by email, or upload it below.</li>
					<li><strong>Your license will be active within <?php echo e( $act ); ?>.</strong> We email the key to <?php echo e( $order['email'] ); ?>.</li>
				</ol>
			<?php elseif ( ! empty( $pay['payoneer']['email'] ) ) : ?>
				<h2>Pay with Payoneer</h2>
				<p>Send <strong><?php echo e( $order['amount'] ); ?></strong> (in USD at the current rate) to our Payoneer account. Put your order ID <strong><?php echo e( $order['id'] ); ?></strong> in the payment note.</p>
				<div class="pay-grid" style="grid-template-columns:1fr">
					<div class="pay-card">
						<h3><span class="pay-logo pay-logo--payo" aria-hidden="true">P</span> Payoneer</h3>
						<div class="num"><span><?php echo e( $pay['payoneer']['email'] ?? '' ); ?></span><button type="button" class="copy" data-copy="<?php echo e( $pay['payoneer']['email'] ?? '' ); ?>">Copy</button></div>
						<small><?php echo e( $pay['payoneer']['name'] ?? '' ); ?></small>
					</div>
				</div>
				<ol class="steps-list">
					<li><strong>Pay</strong> via Payoneer to the email above.</li>
					<li><strong>Save the invoice or a screenshot</strong> of the completed payment.</li>
					<li><strong>Send it</strong> on WhatsApp, by email, or upload it below.</li>
					<li><strong>Your license will be active within <?php echo e( $act ); ?>.</strong> We email the key to <?php echo e( $order['email'] ); ?>.</li>
				</ol>
				<p class="field__hint" style="margin-top:14px">Can&rsquo;t use Payoneer? <a href="contact.php">Contact us</a> and we will find another way.</p>
			<?php else : ?>
				<h2>International payment</h2>
				<p>For orders outside Pakistan, please <a href="contact.php">contact us</a> or message us on WhatsApp with your order ID <strong><?php echo e( $order['id'] ); ?></strong>, and we will share the payment details and the amount in USD.</p>
				<ol class="steps-list">
					<li><strong>Message us</strong> on WhatsApp or by email with your order ID.</li>
					<li><strong>We send</strong> you the payment details and the USD amount.</li>
					<li><strong>Your license is active within <?php echo e( $act ); ?></strong> after we receive payment.</li>
				</ol>
			<?php endif; ?>

			<div class="hero__ctas" style="margin:24px 0 0">
				<a class="btn btn--wa" href="<?php echo e( whatsapp_link( $wa_text ) ); ?>" target="_blank" rel="noopener">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.5-.6 1.8-1.2.2-.6.2-1.1.1-1.2l-.5-.2z"/></svg>
					Send screenshot on WhatsApp
				</a>
				<a class="btn btn--secondary" href="mailto:<?php echo e( cfg( 'admin_email' ) ); ?>?subject=<?php echo e( rawurlencode( 'Payment for order ' . $order['id'] ) ); ?>">Email it instead</a>
			</div>
		</div>

		<div class="panel" style="margin-top:22px" id="upload">
			<h2>Upload your payment screenshot</h2>
			<p>JPG, PNG, WebP or PDF, up to <?php echo e( (string) round( $max / 1048576 ) ); ?> MB. It goes straight to our team.</p>
			<?php form_errors( $errors ); ?>
			<form class="form" method="post" action="payment.php" enctype="multipart/form-data" data-validate>
				<?php echo form_guard_fields( 'payment' ); ?>
				<input type="hidden" name="order" value="<?php echo e( $order['id'] ); ?>">
				<input type="hidden" name="key" value="<?php echo e( order_key( $order['id'] ) ); ?>">
				<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo e( (string) $max ); ?>">
				<div class="field">
					<label for="proof">Screenshot or invoice</label>
					<label class="drop" for="proof">
						<?php echo icon( 'upload' ); ?>
						<strong>Tap to choose a file</strong>
						<span>or drag it here</span>
						<span class="drop__file" aria-live="polite"></span>
						<input id="proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required data-max="<?php echo e( (string) $max ); ?>">
					</label>
				</div>
				<div class="field">
					<label for="transaction">Transaction ID <span class="opt">(optional)</span></label>
					<input class="input" id="transaction" name="transaction" type="text" maxlength="80" value="<?php echo e( $tx ); ?>">
				</div>
				<button class="btn btn--primary btn--block" type="submit">Send payment proof <span class="btn__arrow" aria-hidden="true">&rarr;</span></button>
			</form>
		</div>
	</div>

	<aside class="panel">
		<h2>Order summary</h2>
		<ul class="summary">
			<li>Order ID <strong><?php echo e( $order['id'] ); ?></strong></li>
			<li>Plan <strong><?php echo e( $order['plan_name'] ); ?></strong></li>
			<li>Sites <strong><?php echo e( $order['sites'] ); ?></strong></li>
			<li>Amount <strong><?php echo e( $order['amount'] ); ?></strong></li>
			<li>Name <strong><?php echo e( $order['name'] ); ?></strong></li>
			<li>Email <strong><?php echo e( $order['email'] ); ?></strong></li>
			<li>Country <strong><?php echo e( $order['country'] ); ?></strong></li>
			<li>Pay via <strong><?php echo e( $order['method'] ); ?></strong></li>
		</ul>
		<div class="alert alert--info" style="margin-top:18px">Bookmark this page: the link in your order email brings you back here.</div>
	</aside>
</div>

<?php
page_footer();

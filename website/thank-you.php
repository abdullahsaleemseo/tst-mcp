<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$type = isset( $_GET['type'] ) && is_string( $_GET['type'] ) ? $_GET['type'] : 'contact';
$id   = clean_line( (string) ( $_GET['order'] ?? '' ), 20 );
$key  = clean_line( (string) ( $_GET['key'] ?? '' ), 64 );
$act  = (string) ( cfg( 'payments' )['activation_time'] ?? 'a few hours' );

// Only show the order ID back when the link is signed.
$signed = valid_order_id( $id ) && hash_equals( order_key( $id ), $key );

header( 'X-Robots-Tag: noindex' );
page_header( 'Thank you', 'Thank you for contacting TST MCP.' );
?>
<section class="page-head" style="padding:0">
	<div class="orbs" aria-hidden="true"><span class="orb orb--1"></span><span class="orb orb--2"></span><span class="orb orb--3"></span></div>
	<div class="wrap thanks">
		<div class="thanks__icon"><?php echo icon( 'check' ); ?></div>
		<?php if ( 'payment' === $type ) : ?>
			<h1>Payment proof received!</h1>
			<?php if ( $signed ) : ?><p>Order <span class="order-id"><?php echo e( $id ); ?></span></p><?php endif; ?>
			<p>Thank you! Our team will check your payment and email your license key and the plugin download, usually within <strong><?php echo e( $act ); ?></strong>.</p>
			<p>Need it sooner or have a question? Message us on WhatsApp with your order ID.</p>
			<div class="hero__ctas">
				<a class="btn btn--wa" href="<?php echo e( whatsapp_link( 'Hi! I uploaded the payment proof for my TST MCP order' . ( $signed ? ' ' . $id : '' ) . '.' ) ); ?>" target="_blank" rel="noopener">WhatsApp us</a>
				<?php if ( $signed ) : ?><a class="btn btn--secondary" href="<?php echo e( order_url( $id ) ); ?>">Back to my order</a><?php endif; ?>
				<a class="btn btn--secondary" href="index.php">Home</a>
			</div>
		<?php elseif ( 'order' === $type ) : ?>
			<h1>Order received!</h1>
			<p>We have emailed you the payment instructions. Pay, send us the screenshot, and your license will be active within <strong><?php echo e( $act ); ?></strong>.</p>
			<div class="hero__ctas">
				<?php if ( $signed ) : ?><a class="btn btn--primary" href="<?php echo e( order_url( $id ) ); ?>">See payment instructions</a><?php endif; ?>
				<a class="btn btn--secondary" href="index.php">Home</a>
			</div>
		<?php else : ?>
			<h1>Message sent!</h1>
			<p>Thank you for getting in touch. We usually reply by email within one working day.</p>
			<div class="hero__ctas">
				<a class="btn btn--primary" href="pricing.php">See plans</a>
				<a class="btn btn--secondary" href="index.php">Home</a>
			</div>
		<?php endif; ?>
	</div>
</section>
<?php
page_footer();

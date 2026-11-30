<?php
/**
 * A product's own page, drawn bare for the window an extra bought together
 * is answered in (includes/fbt-frame.php): its add-to-cart form and nothing
 * else, so its options run exactly as they do on its page. The window's own
 * button sends the answers; the form's is hidden (css/fbt-frame.css).
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'bb-fbt-framed' ); ?>>
<?php
while ( have_posts() ) :
	the_post();
	global $product;
	?>
	<div class="woocommerce bb-fbt-frame">
		<div id="product-<?php the_ID(); ?>" <?php wc_product_class( 'bb-fbt-frame-product', $product ); ?>>
			<div class="summary entry-summary">
				<?php
				if ( bundle_boss_fbt_is_grid( $product ) && function_exists( 'addon_boss_render_standalone_grid' ) ) {
					// A quantity grid draws in place of the form, as on its page.
					addon_boss_render_standalone_grid();
				} else {
					woocommerce_template_single_add_to_cart();
				}
				?>
			</div>
		</div>
	</div>
	<?php
endwhile;
// What the shop prints at the foot of every page (a notice bar, a footer
// banner) stays out of the window, which is the form alone: a shop's notice
// sat over a free gift's choices (seen live, 29 Oct 2026). Its scripts and
// styles still run from here.
?>
<div class="bb-fbt-frame-rest" hidden>
<?php wp_footer(); ?>
</div>
</body>
</html>

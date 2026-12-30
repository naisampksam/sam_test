<?php
/**
 * Partner Program (print on demand via the Looma Partner App) — slug: partners.
 *
 * Content from the "Looma Partner App — brief for the website team". Links (register, login,
 * terms, tutorial videos) are set in Appearance → Customize → Looma Business Details.
 *
 * @package Looma_Apparels
 */

get_header();

$looma_register = looma_opt( 'looma_partner_register' );
$looma_login    = looma_opt( 'looma_partner_login' );
$looma_terms    = looma_opt( 'looma_partner_terms' );
$looma_videos   = array(
	array( 'looma_video_en', __( 'Full partner app tutorial', 'looma' ), __( 'English', 'looma' ) ),
	array( 'looma_video_ml', __( 'Full partner app tutorial', 'looma' ), __( 'Malayalam', 'looma' ) ),
	array( 'looma_video_signup', __( 'Sign up & joining amount', 'looma' ), '' ),
	array( 'looma_video_product_en', __( 'How to create a product, in detail', 'looma' ), __( 'English', 'looma' ) ),
	array( 'looma_video_product_ml', __( 'How to create a product, in detail', 'looma' ), __( 'Malayalam', 'looma' ) ),
	array( 'looma_video_shopify', __( 'Connect Shopify', 'looma' ), '' ),
);
// Only videos that have a link are shown.
$looma_videos = array_values( array_filter( $looma_videos, function ( $v ) { return '' !== trim( (string) looma_opt( $v[0] ) ); } ) );
?>
<main id="main">
	<header class="page-hero partner-hero">
		<div class="container">
			<nav class="crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'looma' ); ?>">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'looma' ); ?></a>
				<span aria-hidden="true">/</span> <span aria-current="page"><?php echo esc_html( get_the_title() ); ?></span>
			</nav>
			<p class="eyebrow"><span class="partner-new"><?php esc_html_e( 'New', 'looma' ); ?></span> <?php esc_html_e( 'Looma Partner App · Print on demand', 'looma' ); ?></p>
			<h1 class="page-hero-title"><?php esc_html_e( 'Start your clothing brand —', 'looma' ); ?> <span><?php esc_html_e( 'we print, pack and ship.', 'looma' ); ?></span></h1>
			<p class="page-hero-sub"><?php esc_html_e( 'Create T-shirts with your designs, sell anywhere, and Looma delivers every order to your customer under your brand. No stock. No machines. Start with just ₹1,000 in your wallet.', 'looma' ); ?></p>
			<div class="hero-actions partner-actions">
				<a class="btn btn-dark btn-lg" href="<?php echo esc_url( $looma_register ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Become a partner', 'looma' ); ?> <?php looma_the_icon( 'arrow' ); ?></a>
				<a class="btn btn-outline btn-lg" href="<?php echo esc_url( $looma_login ); ?>" target="_blank" rel="noopener"><?php looma_the_icon( 'users' ); ?> <?php esc_html_e( 'Partner login', 'looma' ); ?></a>
				<?php if ( $looma_videos ) : ?><a class="btn btn-ghost btn-lg" href="#videos"><?php esc_html_e( '▶ Watch the tutorial', 'looma' ); ?></a><?php endif; ?>
			</div>
		</div>
	</header>

	<section class="section section-tight">
		<div class="container feature-split">
			<div>
				<p class="eyebrow"><?php esc_html_e( 'What it is', 'looma' ); ?></p>
				<h2 class="section-title"><?php esc_html_e( 'Sell custom T-shirts without stock, machines or packing', 'looma' ); ?></h2>
				<p class="section-sub"><?php esc_html_e( 'The Looma Partner App lets any clothing brand, Instagram seller or Shopify store sell custom T-shirts. You create products with your own designs, your customers order, and Looma prints, packs and ships each order directly to your customer under your brand — blind shipping, so Looma’s name is not shown. Orders can come in automatically from Shopify, money is handled through a simple wallet, and Cash on Delivery is supported.', 'looma' ); ?></p>
			</div>
			<div>
				<p class="eyebrow"><?php esc_html_e( 'Who it is for', 'looma' ); ?></p>
				<ul class="icon-list partner-who">
					<li><span class="usp-icon"><?php looma_the_icon( 'hoodie' ); ?></span><div><h3><?php esc_html_e( 'New clothing brands', 'looma' ); ?></h3><p><?php esc_html_e( 'Start without buying stock.', 'looma' ); ?></p></div></li>
					<li><span class="usp-icon"><?php looma_the_icon( 'instagram' ); ?></span><div><h3><?php esc_html_e( 'Instagram & WhatsApp sellers', 'looma' ); ?></h3><p><?php esc_html_e( 'Take the order, we deliver it.', 'looma' ); ?></p></div></li>
					<li><span class="usp-icon"><?php looma_the_icon( 'store' ); ?></span><div><h3><?php esc_html_e( 'Shopify store owners', 'looma' ); ?></h3><p><?php esc_html_e( 'Automatic order fulfilment.', 'looma' ); ?></p></div></li>
					<li><span class="usp-icon"><?php looma_the_icon( 'box' ); ?></span><div><h3><?php esc_html_e( 'Brands ordering in bulk', 'looma' ); ?></h3><p><?php esc_html_e( 'Bulk orders delivered to yourself.', 'looma' ); ?></p></div></li>
				</ul>
			</div>
		</div>
	</section>

	<section class="section section-tint">
		<div class="container">
			<div class="section-head center">
				<div>
					<p class="eyebrow"><?php esc_html_e( 'How it works', 'looma' ); ?></p>
					<h2 class="section-title"><?php esc_html_e( 'Four simple steps', 'looma' ); ?></h2>
				</div>
			</div>
			<ol class="steps steps-4">
				<li><span class="step-icon"><?php looma_the_icon( 'users' ); ?></span><h3><?php esc_html_e( 'Sign up', 'looma' ); ?></h3><p><?php esc_html_e( 'At partners.loomaapparels.com — fill in your business details, choose a username and password, and accept the Terms & Conditions.', 'looma' ); ?></p></li>
				<li><span class="step-icon"><?php looma_the_icon( 'card' ); ?></span><h3><?php esc_html_e( 'Add ₹1,000 to your wallet', 'looma' ); ?></h3><p><?php esc_html_e( 'Pay by UPI (scan the QR, send the screenshot). This is not a fee — the full amount stays in your wallet for orders. Looma checks it and approves your account.', 'looma' ); ?></p></li>
				<li><span class="step-icon"><?php looma_the_icon( 'sparkle' ); ?></span><h3><?php esc_html_e( 'Create your products', 'looma' ); ?></h3><p><?php esc_html_e( 'Put your design on the T-shirt in the online designer and see the live mock-up and the price.', 'looma' ); ?></p></li>
				<li><span class="step-icon"><?php looma_the_icon( 'truck' ); ?></span><h3><?php esc_html_e( 'Sell — we print, pack & ship', 'looma' ); ?></h3><p><?php esc_html_e( 'Send orders one by one, by Excel, or automatically from Shopify. Looma prints, packs and ships to your customer.', 'looma' ); ?></p></li>
			</ol>
			<p class="center partner-cta-line"><a class="btn btn-dark btn-lg" href="<?php echo esc_url( $looma_register ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Become a partner', 'looma' ); ?> <?php looma_the_icon( 'arrow' ); ?></a></p>
		</div>
	</section>

	<section class="section">
		<div class="container">
			<div class="section-head">
				<div>
					<p class="eyebrow"><?php esc_html_e( 'Features — all live today', 'looma' ); ?></p>
					<h2 class="section-title"><?php esc_html_e( 'Everything you need to run your brand', 'looma' ); ?></h2>
				</div>
			</div>
			<div class="partner-features">
				<div class="usp"><span class="usp-icon"><?php looma_the_icon( 'sparkle' ); ?></span><h3><?php esc_html_e( 'Create products', 'looma' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Online designer: front, back, left and right sleeve — upload artwork or add text, drag to place.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Live mock-up on the real T-shirt colour; each side’s picture is saved with the product.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Print size Pocket, A6, A5, A4, A3 or A2 in one tap, or an exact custom width. Both sleeves can be printed.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Price shown upfront per T-shirt, plus the delivered price in Kerala / outside Kerala.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Your own brand neck label — free with an A4, A3 or A2 print.', 'looma' ); ?></li>
						<li><?php esc_html_e( '“Need help? WhatsApp Looma” — our team can help make the design.', 'looma' ); ?></li>
					</ul>
				</div>
				<div class="usp"><span class="usp-icon"><?php looma_the_icon( 'store' ); ?></span><h3><?php esc_html_e( 'Shopify integration', 'looma' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Import all your Shopify products in one go (CSV export from Shopify).', 'looma' ); ?></li>
						<li><?php esc_html_e( 'New Shopify orders reach Looma automatically; cancellations sync too.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Export products made in Looma to Shopify, with your selling price.', 'looma' ); ?></li>
					</ul>
				</div>
				<div class="usp"><span class="usp-icon"><?php looma_the_icon( 'bag' ); ?></span><h3><?php esc_html_e( 'Orders', 'looma' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Ship to your customer (blind shipping, your brand on the label) or to yourself (bulk orders).', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Prepaid or Cash on Delivery.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Bulk orders by Excel upload.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Use your own courier: upload the shipping label (works for marketplace labels too).', 'looma' ); ?></li>
						<li><?php esc_html_e( 'See the full bill before sending; change or cancel before Looma accepts, request a change after.', 'looma' ); ?></li>
					</ul>
				</div>
				<div class="usp"><span class="usp-icon"><?php looma_the_icon( 'whatsapp' ); ?></span><h3><?php esc_html_e( 'Tracking', 'looma' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Every order’s progress in the app, with the tracking number once shipped.', 'looma' ); ?></li>
						<li><?php esc_html_e( '“Send tracking” shares it with your customer on WhatsApp in one tap.', 'looma' ); ?></li>
					</ul>
				</div>
				<div class="usp"><span class="usp-icon"><?php looma_the_icon( 'bank' ); ?></span><h3><?php esc_html_e( 'Money', 'looma' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Wallet: recharge by UPI QR from any UPI app; balance always visible.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Payment options set per partner: wallet (prepaid), pay per order, daily bill or credit.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'COD money is credited when the courier pays Looma — send it to your bank or move it to your wallet.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Statements, sales reports and GST invoices (with GSTIN).', 'looma' ); ?></li>
					</ul>
				</div>
				<div class="usp"><span class="usp-icon"><?php looma_the_icon( 'shield' ); ?></span><h3><?php esc_html_e( 'Returns & account', 'looma' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Returned (RTO) printed T-shirts are kept as your stock and can go to your next customer (packing + shipping only).', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Works on phone and computer — “Add to Home Screen” opens it like an app.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Team logins, your return address and brand name on labels, customer book, Help page with tutorials in English and Malayalam.', 'looma' ); ?></li>
						<li><?php esc_html_e( 'Security: login lock after wrong passwords, bank-checked payments.', 'looma' ); ?></li>
					</ul>
				</div>
			</div>
		</div>
	</section>

	<section class="section section-tint">
		<div class="container">
			<div class="section-head">
				<div>
					<p class="eyebrow"><?php esc_html_e( 'Products', 'looma' ); ?></p>
					<h2 class="section-title"><?php esc_html_e( 'Premium oversized and regular T-shirts', 'looma' ); ?></h2>
				</div>
			</div>
			<div class="table-scroll">
				<table class="table table-matrix partner-table">
					<thead><tr><th><?php esc_html_e( 'Product', 'looma' ); ?></th><th><?php esc_html_e( 'GSM', 'looma' ); ?></th><th><?php esc_html_e( 'Colours', 'looma' ); ?></th><th><?php esc_html_e( 'Sizes', 'looma' ); ?></th></tr></thead>
					<tbody>
						<tr><td><?php esc_html_e( 'Oversized Fit — French Terry', 'looma' ); ?></td><td>250</td><td><?php esc_html_e( 'Black, Royal Blue, Lavender, Red, Green, White, Beige, Brick, Navy Blue', 'looma' ); ?></td><td>XS–XXL</td></tr>
						<tr><td><?php esc_html_e( 'Oversized Fit — Acid Wash', 'looma' ); ?></td><td>250</td><td><?php esc_html_e( 'Black, Green, Royal Blue', 'looma' ); ?></td><td>XS–XXL</td></tr>
						<tr><td><?php esc_html_e( 'Full Sleeve Oversized Fit', 'looma' ); ?></td><td>250</td><td><?php esc_html_e( 'Black', 'looma' ); ?></td><td>XS–XXL</td></tr>
						<tr><td><?php esc_html_e( 'Oversized Fit', 'looma' ); ?></td><td>190</td><td><?php esc_html_e( 'Black, White', 'looma' ); ?></td><td>XS–XXL</td></tr>
						<tr><td><?php esc_html_e( 'Regular Fit — Single Jersey', 'looma' ); ?></td><td>190</td><td><?php esc_html_e( 'Black, White, Red', 'looma' ); ?></td><td>XS–XXL</td></tr>
					</tbody>
				</table>
			</div>
			<p class="partner-note"><?php esc_html_e( 'Printing: DTF (main) and embroidery, on the front, back, left sleeve and right sleeve. Print size goes by the design’s width — up to 4.15 in = A6, 5.85 in = A5, 8.3 in = A4, 11.7 in = A3, 16.5 in = A2 (a design taller than its size goes one size up). The colour list can change.', 'looma' ); ?></p>
		</div>
	</section>

	<section class="section">
		<div class="container">
			<div class="section-head">
				<div>
					<p class="eyebrow"><?php esc_html_e( 'Pricing', 'looma' ); ?></p>
					<h2 class="section-title"><?php esc_html_e( 'Transparent prices', 'looma' ); ?></h2>
					<p class="section-sub"><?php esc_html_e( 'See the exact price in the app before you order. Wholesale prices from 10 pieces.', 'looma' ); ?></p>
				</div>
			</div>
			<div class="table-scroll">
				<table class="table table-matrix partner-table">
					<thead><tr><th><?php esc_html_e( 'Item', 'looma' ); ?></th><th><?php esc_html_e( 'Price', 'looma' ); ?></th></tr></thead>
					<tbody>
						<tr><td><?php esc_html_e( 'T-shirt (per piece)', 'looma' ); ?></td><td><?php printf( esc_html__( 'From %s — see each style in the shop; the exact price is shown in the app', 'looma' ), esc_html( looma_rupee( min( array_map( 'looma_from_price', looma_products() ) ) ) ) ); ?></td></tr>
						<tr><td><?php esc_html_e( 'DTF print per piece', 'looma' ); ?><small><?php esc_html_e( '1–9 pcs / 10+ pcs', 'looma' ); ?></small></td><td>A2 ₹200 / ₹175 · A3 ₹135 / ₹100 · A4 ₹95 / ₹70 · A5 ₹60 / ₹50 · A6 ₹40 / ₹30 · <?php esc_html_e( 'Pocket', 'looma' ); ?> ₹20 / ₹10</td></tr>
						<tr><td><?php esc_html_e( 'Neck label', 'looma' ); ?></td><td><?php esc_html_e( 'Free with an A4 / A3 / A2 print, otherwise ₹10 (1–9) / ₹5 (10+)', 'looma' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Shipping (default)', 'looma' ); ?></td><td><?php esc_html_e( 'Single orders: ₹60 Kerala / ₹80 outside Kerala per box of 3 pieces, +₹20 each extra piece. Bulk orders: by weight', 'looma' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Wholesale', 'looma' ); ?></td><td><?php esc_html_e( 'Lower prices from 10 pieces in one order', 'looma' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'GST', 'looma' ); ?></td><td><?php esc_html_e( '5% on T-shirts, added on the bill', 'looma' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Joining amount', 'looma' ); ?></td><td><?php esc_html_e( '₹1,000 — goes fully into your wallet and is used for orders', 'looma' ); ?></td></tr>
					</tbody>
				</table>
			</div>
		</div>
	</section>

	<?php if ( $looma_videos ) : ?>
	<section class="section section-tint" id="videos">
		<div class="container">
			<div class="section-head">
				<div>
					<p class="eyebrow"><?php esc_html_e( 'Tutorials', 'looma' ); ?></p>
					<h2 class="section-title"><?php esc_html_e( 'Watch how it works', 'looma' ); ?></h2>
					<p class="section-sub"><?php esc_html_e( 'Step-by-step videos in English and Malayalam.', 'looma' ); ?></p>
				</div>
			</div>
			<div class="partner-videos">
				<?php foreach ( $looma_videos as $looma_v ) : ?>
					<?php
					$looma_url = looma_opt( $looma_v[0] );
					$looma_yt  = looma_youtube_id( $looma_url );
					$looma_t   = $looma_v[1] . ( $looma_v[2] ? ' (' . $looma_v[2] . ')' : '' );
					?>
					<figure class="partner-video">
						<?php if ( $looma_yt ) : ?>
							<div class="partner-video-frame"><iframe src="<?php echo esc_url( 'https://www.youtube-nocookie.com/embed/' . $looma_yt . '?rel=0' ); ?>" title="<?php echo esc_attr( $looma_t ); ?>" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
						<?php else : ?>
							<a class="partner-video-frame partner-video-link" href="<?php echo esc_url( $looma_url ); ?>" target="_blank" rel="noopener"><span>▶</span><?php esc_html_e( 'Open video', 'looma' ); ?></a>
						<?php endif; ?>
						<figcaption><?php echo esc_html( $looma_t ); ?></figcaption>
					</figure>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<section class="section">
		<div class="container faq-wrap">
			<div>
				<p class="eyebrow"><?php esc_html_e( 'Good to know', 'looma' ); ?></p>
				<h2 class="section-title"><?php esc_html_e( 'Partner questions', 'looma' ); ?></h2>
				<p class="section-sub"><?php printf( esc_html__( 'Questions? WhatsApp or call %s.', 'looma' ), esc_html( looma_opt( 'looma_phone' ) ) ); ?></p>
				<a class="btn btn-wa" href="<?php echo esc_url( looma_whatsapp_link( 'Hi Looma Apparels, I would like to know about the Partner Program.' ) ); ?>" target="_blank" rel="noopener"><?php looma_the_icon( 'whatsapp' ); ?> <?php esc_html_e( 'Ask on WhatsApp', 'looma' ); ?></a>
			</div>
			<?php
			looma_faq(
				array(
					array( __( 'Is the ₹1,000 a fee?', 'looma' ), __( 'No. It goes fully into your wallet and is used for your orders.', 'looma' ) ),
					array( __( 'Do I need to buy stock?', 'looma' ), __( 'No. Each T-shirt is printed when your customer orders.', 'looma' ) ),
					array( __( 'Will my customer see Looma’s name?', 'looma' ), __( 'No. Your brand name and return address are printed on the shipping label.', 'looma' ) ),
					array( __( 'Can I connect my Shopify store?', 'looma' ), __( 'Yes. Import your products once; new orders then come to Looma automatically.', 'looma' ) ),
					array( __( 'Do you support Cash on Delivery?', 'looma' ), __( 'Yes. The COD money is credited to you when the courier pays Looma.', 'looma' ) ),
					array( __( 'What if a parcel comes back?', 'looma' ), __( 'The printed T-shirts are kept as your stock and can be sent to your next customer.', 'looma' ) ),
					array( __( 'Can I order just one piece?', 'looma' ), __( 'Yes. Wholesale prices start from 10 pieces in one order.', 'looma' ) ),
					array( __( 'Can I use any design?', 'looma' ), __( 'Only designs you own or have rights to. No copyrighted logos or offensive prints. As the brand, you are responsible for your designs.', 'looma' ) ),
					array( __( 'Do you sell on Myntra, Amazon or Flipkart for me?', 'looma' ), __( 'There is no direct marketplace integration yet. You can still fulfil those orders: upload the marketplace shipping label with the order.', 'looma' ) ),
					array( __( 'How do I get help?', 'looma' ), __( 'Use the Help page in the app or WhatsApp us.', 'looma' ) ),
				)
			);
			?>
		</div>
	</section>

	<section class="section section-tint section-tight">
		<div class="container legal partner-terms">
			<h2><?php esc_html_e( 'Key partner terms', 'looma' ); ?></h2>
			<ul>
				<li><?php esc_html_e( 'Real business details, one account per business.', 'looma' ); ?></li>
				<li><?php esc_html_e( 'Payments count only when they reach Looma’s bank — fake screenshots close the account.', 'looma' ); ?></li>
				<li><?php esc_html_e( 'Wallet money is for orders and is refunded (minus dues) when an account closes.', 'looma' ); ?></li>
				<li><?php esc_html_e( 'Designs must be your own; the brand, not Looma, is responsible for copyright.', 'looma' ); ?></li>
				<li><?php esc_html_e( 'Colours can vary slightly between production batches — order a sample to confirm the colour before bulk orders. No refunds for colour differences.', 'looma' ); ?></li>
				<li><?php esc_html_e( 'Mock-ups are previews. Printing faults reported with photos within 3 days are reprinted or credited; custom-printed pieces are not refunded.', 'looma' ); ?></li>
				<li><?php esc_html_e( 'Indian law; courts in Kerala.', 'looma' ); ?></li>
			</ul>
			<p><a href="<?php echo esc_url( $looma_terms ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Read the full partner Terms & Conditions', 'looma' ); ?></a></p>
		</div>
	</section>

	<section class="cta-band">
		<div class="container cta-inner">
			<div>
				<h2 class="cta-title"><?php esc_html_e( 'Ready to launch your brand?', 'looma' ); ?></h2>
				<p class="cta-text"><?php esc_html_e( 'Sign up in minutes. Add ₹1,000 to your wallet, create your first product and start selling.', 'looma' ); ?></p>
			</div>
			<div class="cta-actions">
				<a class="btn btn-light btn-lg" href="<?php echo esc_url( $looma_register ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Become a partner', 'looma' ); ?> <?php looma_the_icon( 'arrow' ); ?></a>
				<a class="btn btn-ghost-light btn-lg" href="<?php echo esc_url( $looma_login ); ?>" target="_blank" rel="noopener"><?php looma_the_icon( 'users' ); ?> <?php esc_html_e( 'Partner login', 'looma' ); ?></a>
			</div>
		</div>
	</section>
</main>
<?php
get_footer();

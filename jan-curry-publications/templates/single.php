<?php
/**
 * Article de publication : titre, image principale, quatre directions, photo originale, navigation.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div id="main-content" class="jcp-page">
	<div class="container">
		<div id="content-area" class="clearfix">
			<div id="left-area">
				<?php
				while ( have_posts() ) :
					the_post();
					$jcp_id    = get_the_ID();
					$jcp_imgs  = jcp_get_images( $jcp_id );
					$jcp_title = get_the_title();
					$jcp_slots = jcp_slots();
					?>
					<article id="post-<?php echo (int) $jcp_id; ?>" <?php post_class( 'jcp jcp-single' ); ?>>
						<header class="jcp-single-head">
							<div class="jcp-single-titles">
								<h1 class="jcp-single-title entry-title"><?php echo esc_html( $jcp_title ); ?></h1>
								<time class="jcp-single-date" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'j F Y' ) ); ?></time>
							</div>
							<?php if ( jcp_user_can_edit( $jcp_id ) ) : ?>
								<a class="jcp-edit" href="<?php echo esc_url( jcp_editor_url( $jcp_id ) ); ?>" title="Modifier cet article" aria-label="Modifier cet article"><?php echo jcp_pencil_svg(); // phpcs:ignore ?></a>
							<?php endif; ?>
						</header>

						<figure class="jcp-main">
							<a href="<?php echo esc_url( jcp_full_url( $jcp_imgs['main'] ) ); ?>" data-jcp-lb data-caption="<?php echo esc_attr( $jcp_title ); ?>">
								<?php echo jcp_img( $jcp_imgs['main'], 'large', array( 'alt' => $jcp_title, 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width: 980px) 100vw, 1080px' ) ); // phpcs:ignore ?>
							</a>
						</figure>

						<div class="jcp-dirs">
							<?php foreach ( jcp_direction_keys() as $k ) : ?>
								<figure class="jcp-dir jcp-dir-<?php echo esc_attr( $k ); ?>">
									<?php if ( $jcp_imgs[ $k ]['id'] || $jcp_imgs[ $k ]['url'] ) : ?>
										<a href="<?php echo esc_url( jcp_full_url( $jcp_imgs[ $k ] ) ); ?>" data-jcp-lb data-caption="<?php echo esc_attr( $jcp_slots[ $k ] ); ?>">
											<?php echo jcp_img( $jcp_imgs[ $k ], 'medium_large', array( 'alt' => $jcp_title . ' | ' . $jcp_slots[ $k ], 'sizes' => '(max-width: 980px) 25vw, 270px' ) ); // phpcs:ignore ?>
										</a>
									<?php else : ?>
										<span class="jcp-dir-empty"></span>
									<?php endif; ?>
									<figcaption><?php echo esc_html( $jcp_slots[ $k ] ); ?></figcaption>
								</figure>
							<?php endforeach; ?>
						</div>

						<?php if ( $jcp_imgs['original']['id'] || $jcp_imgs['original']['url'] ) : ?>
							<p class="jcp-original-label">Photo d’origine</p>
							<figure class="jcp-original">
								<a href="<?php echo esc_url( jcp_full_url( $jcp_imgs['original'] ) ); ?>" data-jcp-lb data-caption="<?php echo esc_attr( $jcp_title . ' | photo originale' ); ?>">
									<?php echo jcp_img( $jcp_imgs['original'], 'large', array( 'alt' => $jcp_title . ' | photo originale', 'sizes' => '(max-width: 980px) 100vw, 1080px' ) ); // phpcs:ignore ?>
								</a>
							</figure>
						<?php endif; ?>

						<?php jcp_render_nav( get_post() ); ?>
					</article>
				<?php endwhile; ?>
			</div>
		</div>
	</div>
</div>
<?php
get_footer();

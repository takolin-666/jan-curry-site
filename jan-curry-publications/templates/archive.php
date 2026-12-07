<?php
/**
 * Page de la catégorie des publications : zone d'ajout, liste avec miniatures.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div id="main-content" class="jcp-page">
	<div class="container">
		<div id="content-area" class="clearfix">
			<div id="left-area">
				<div class="jcp jcp-archive">
					<?php jcp_render_add_zone(); ?>

					<?php if ( have_posts() ) : ?>
						<div class="jcp-list">
							<?php
							while ( have_posts() ) :
								the_post();
								jcp_render_item( get_post() );
							endwhile;
							?>
						</div>

						<?php
						$older = get_next_posts_link( '&laquo; Entrées précédentes' );
						$newer = get_previous_posts_link( 'Entrées suivantes &raquo;' );
						if ( $older || $newer ) :
							?>
							<nav class="jcp-pager" aria-label="Pages des publications">
								<span class="jcp-pager-older"><?php echo $older; // phpcs:ignore ?></span>
								<span class="jcp-pager-newer"><?php echo $newer; // phpcs:ignore ?></span>
							</nav>
						<?php endif; ?>
					<?php else : ?>
						<p class="jcp-empty">Aucune publication pour le moment.</p>
					<?php endif; ?>
				</div>
			</div>
			<?php
			if ( jcp_opt( 'sidebar_archive' ) ) {
				get_sidebar();
			}
			?>
		</div>
	</div>
</div>
<?php
get_footer();

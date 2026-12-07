<?php
/**
 * Éditeur simplifié : titre, image principale, quatre directions, photo originale.
 * Les droits sont vérifiés dans template_redirect avant l'affichage.
 */

defined( 'ABSPATH' ) || exit;

$jcp_v       = (string) get_query_var( 'jcp_editor' );
$jcp_post_id = 'new' === $jcp_v ? 0 : (int) $jcp_v;
$jcp_post    = $jcp_post_id ? get_post( $jcp_post_id ) : null;
$jcp_slots   = jcp_slots();

$jcp_title  = $jcp_post ? $jcp_post->post_title : '';
$jcp_date   = $jcp_post ? get_post_time( 'Y-m-d', false, $jcp_post ) : current_time( 'Y-m-d' );
$jcp_ids    = array_fill_keys( array_keys( $jcp_slots ), 0 );
$jcp_errors = array();

if ( $jcp_post ) {
	$jcp_found = jcp_get_images( $jcp_post_id );
	if ( $jcp_found ) {
		foreach ( $jcp_found as $k => $it ) {
			$jcp_ids[ $k ] = (int) $it['id'];
		}
	}
}

$jcp_saved_form = get_transient( 'jcp_form_' . get_current_user_id() );
if ( isset( $_GET['jcp_err'] ) && is_array( $jcp_saved_form ) ) { // phpcs:ignore
	$jcp_title  = $jcp_saved_form['title'];
	$jcp_date   = $jcp_saved_form['date'] ? $jcp_saved_form['date'] : $jcp_date;
	$jcp_errors = (array) $jcp_saved_form['errors'];
	foreach ( (array) $jcp_saved_form['imgs'] as $k => $id ) {
		if ( isset( $jcp_ids[ $k ] ) ) {
			$jcp_ids[ $k ] = (int) $id;
		}
	}
}

$jcp_status = $jcp_post ? $jcp_post->post_status : 'new';
$jcp_cancel = $jcp_post && 'publish' === $jcp_status ? get_permalink( $jcp_post ) : jcp_category_link();

/** Rendu d'un emplacement d'image. */
$jcp_slot = function ( $key, $label, $variant ) use ( $jcp_ids ) {
	$id    = $jcp_ids[ $key ];
	$thumb = $id ? wp_get_attachment_image_url( $id, 'medium_large' ) : '';
	$meta  = $id ? wp_get_attachment_metadata( $id ) : array();
	$dims  = ( $meta && ! empty( $meta['width'] ) ) ? $meta['width'] . ' × ' . $meta['height'] . ' px' : '';
	?>
	<div class="jcp-slot jcp-slot-<?php echo esc_attr( $variant ); ?><?php echo $id ? ' has-image' : ''; ?>" data-key="<?php echo esc_attr( $key ); ?>">
		<input type="hidden" name="jcp_img[<?php echo esc_attr( $key ); ?>]" value="<?php echo (int) $id; ?>">
		<label class="jcp-drop">
			<input type="file" accept="image/jpeg,image/png,image/webp" class="jcp-file">
			<img class="jcp-preview" src="<?php echo esc_url( $thumb ); ?>" alt="">
			<span class="jcp-drop-hint"><span class="jcp-drop-plus" aria-hidden="true">+</span><span>Choisir ou déposer</span></span>
			<span class="jcp-progress"><span></span></span>
		</label>
		<div class="jcp-slot-foot">
			<span class="jcp-slot-label"><?php echo esc_html( $label ); ?></span>
			<span class="jcp-slot-info"><?php echo esc_html( $dims ); ?></span>
			<button type="button" class="jcp-slot-clear" aria-label="Retirer l’image <?php echo esc_attr( $label ); ?>">&times;</button>
		</div>
	</div>
	<?php
};

get_header();
?>
<div id="main-content" class="jcp-page">
	<div class="container">
		<div id="content-area" class="clearfix">
			<div id="left-area">
				<div class="jcp jcp-editor">
					<div class="jcp-editor-head">
						<h1><?php echo $jcp_post ? 'Modifier un article' : 'Ajouter un article'; ?></h1>
						<?php if ( $jcp_post ) : ?>
							<span class="jcp-badge jcp-badge-<?php echo esc_attr( $jcp_status ); ?>"><?php echo esc_html( 'publish' === $jcp_status ? 'publié' : ( 'future' === $jcp_status ? 'programmé' : 'non publié' ) ); ?></span>
						<?php endif; ?>
					</div>

					<?php if ( isset( $_GET['jcp_saved'] ) ) : // phpcs:ignore ?>
						<div class="jcp-notice jcp-notice-ok">Enregistré.
							<?php if ( $jcp_post ) : ?>
								<a href="<?php echo esc_url( get_preview_post_link( $jcp_post ) ); ?>" target="_blank" rel="noopener">Aperçu</a>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( $jcp_errors ) : ?>
						<div class="jcp-notice jcp-notice-err"><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $jcp_errors ) ), array( 'br' => array() ) ); ?></div>
					<?php endif; ?>
					<?php if ( $jcp_post && ! get_post_meta( $jcp_post_id, '_jcp_images', true ) ) : ?>
						<div class="jcp-notice">Cet article a été créé avec Divi. À l’enregistrement, il passera à la mise en page de l’éditeur photo (l’ancien contenu reste sauvegardé).</div>
					<?php endif; ?>

					<form id="jcp-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
						<input type="hidden" name="action" value="jcp_save">
						<input type="hidden" name="post_id" value="<?php echo (int) $jcp_post_id; ?>">
						<?php wp_nonce_field( 'jcp_save', 'jcp_nonce' ); ?>

						<div class="jcp-field">
							<label for="jcp-title">Titre</label>
							<input id="jcp-title" type="text" name="jcp_title" value="<?php echo esc_attr( $jcp_title ); ?>" required maxlength="200" autocomplete="off">
						</div>

						<div class="jcp-bulk">
							<label class="jcp-bulk-btn">
								<input type="file" accept="image/jpeg,image/png,image/webp" multiple class="jcp-bulk-file">
								Déposer les six images d’un coup
							</label>
							<span class="jcp-bulk-help">Les noms de fichiers contenant bas, droite, gauche, haut ou orig sont rangés automatiquement. Les autres remplissent les cases vides dans l’ordre.</span>
						</div>

						<h2 class="jcp-section">Image principale</h2>
						<?php $jcp_slot( 'main', $jcp_slots['main'], 'large' ); ?>

						<h2 class="jcp-section">Les quatre directions</h2>
						<div class="jcp-slots4">
							<?php
							foreach ( jcp_direction_keys() as $k ) {
								$jcp_slot( $k, $jcp_slots[ $k ], 'small' );
							}
							?>
						</div>

						<h2 class="jcp-section">Photo originale</h2>
						<?php $jcp_slot( 'original', $jcp_slots['original'], 'large' ); ?>

						<p class="jcp-help">Les images plus grandes que <?php echo (int) jcp_opt( 'max_size' ); ?> × <?php echo (int) jcp_opt( 'max_size' ); ?> px sont rééchantillonnées automatiquement. Formats acceptés : JPEG, PNG, WebP.</p>

						<div class="jcp-field jcp-field-inline">
							<label for="jcp-date">Date de publication</label>
							<input id="jcp-date" type="date" name="jcp_date" value="<?php echo esc_attr( $jcp_date ); ?>">
						</div>

						<div class="jcp-actions">
							<button type="submit" name="jcp_status" value="publish" class="jcp-btn jcp-btn-primary"><?php echo $jcp_post && 'publish' === $jcp_status ? 'Mettre à jour' : 'Publier'; ?></button>
							<button type="submit" name="jcp_status" value="draft" class="jcp-btn"><?php echo $jcp_post && 'publish' === $jcp_status ? 'Repasser en brouillon' : 'Enregistrer comme brouillon'; ?></button>
							<a class="jcp-btn jcp-btn-link" href="<?php echo esc_url( $jcp_cancel ); ?>">Annuler</a>
						</div>
						<p class="jcp-form-msg" role="status" aria-live="polite"></p>
					</form>

					<?php if ( $jcp_post && current_user_can( 'delete_post', $jcp_post_id ) ) : ?>
						<form class="jcp-trash" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Mettre cet article à la corbeille ?');">
							<input type="hidden" name="action" value="jcp_trash">
							<input type="hidden" name="post_id" value="<?php echo (int) $jcp_post_id; ?>">
							<?php wp_nonce_field( 'jcp_trash_' . $jcp_post_id, 'jcp_nonce' ); ?>
							<button type="submit" class="jcp-btn jcp-btn-danger">Mettre à la corbeille</button>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>
<?php
get_footer();

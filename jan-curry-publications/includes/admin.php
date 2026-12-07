<?php
/**
 * Administration : réglages, analyse des articles existants, mises à jour.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'Publications photo', 'Publications photo', 'manage_options', 'jcp', 'jcp_admin_page', 'dashicons-format-gallery', 25 );
} );

add_action( 'admin_init', function () {
	register_setting( 'jcp', 'jcp_settings', array( 'sanitize_callback' => 'jcp_sanitize_settings' ) );
} );

add_filter( 'plugin_action_links_' . plugin_basename( JCP_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=jcp' ) ) . '">Réglages</a>' );
	return $links;
} );

function jcp_sanitize_settings( $in ) {
	$old = jcp_opt();
	$d   = jcp_defaults();
	$in  = is_array( $in ) ? $in : array();
	$out = array();

	$out['category'] = isset( $in['category'] ) ? sanitize_title( $in['category'] ) : $old['category'];
	if ( '' === $out['category'] ) {
		$out['category'] = $d['category'];
	}
	foreach ( array( 'label_bas', 'label_droite', 'label_gauche', 'label_haut' ) as $k ) {
		$v         = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		$out[ $k ] = '' !== $v ? $v : $d[ $k ];
	}
	$out['max_size'] = max( 800, min( 8000, absint( $in['max_size'] ?? $d['max_size'] ) ) );
	$out['quality']  = max( 50, min( 100, absint( $in['quality'] ?? $d['quality'] ) ) );
	$out['thumb_px'] = max( 48, min( 400, absint( $in['thumb_px'] ?? $d['thumb_px'] ) ) );
	$out['layout'] = ( isset( $in['layout'] ) && 'galerie' === $in['layout'] ) ? 'galerie' : 'liste';
	foreach ( array( 'show_dates', 'auto_update' ) as $k ) {
		$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
	}
	$branch           = isset( $in['gh_branch'] ) ? preg_replace( '/[^A-Za-z0-9._\/-]/', '', $in['gh_branch'] ) : '';
	$out['gh_branch'] = '' !== $branch ? $branch : 'main';

	$token = isset( $in['gh_token'] ) ? trim( sanitize_text_field( $in['gh_token'] ) ) : '';
	if ( ! empty( $in['gh_token_clear'] ) ) {
		$out['gh_token'] = '';
	} elseif ( '' === $token ) {
		$out['gh_token'] = $old['gh_token'];
	} else {
		$out['gh_token'] = $token;
	}

	if ( $out['gh_token'] !== $old['gh_token'] || $out['gh_branch'] !== $old['gh_branch'] ) {
		delete_site_transient( 'jcp_remote' );
	}
	return $out;
}

add_action( 'admin_post_jcp_check_updates', function () {
	if ( ! current_user_can( 'update_plugins' ) ) {
		wp_die( 'Droits insuffisants.', 403 );
	}
	check_admin_referer( 'jcp_check_updates' );
	JCP_Updater::remote( true );
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	wp_safe_redirect( admin_url( 'admin.php?page=jcp&tab=maj&checked=1' ) );
	exit;
} );

add_action( 'admin_post_jcp_reparse', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Droits insuffisants.', 403 );
	}
	check_admin_referer( 'jcp_reparse' );
	delete_post_meta_by_key( '_jcp_parsed' );
	wp_safe_redirect( admin_url( 'admin.php?page=jcp&tab=articles&reparsed=1' ) );
	exit;
} );

function jcp_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'reglages'; // phpcs:ignore
	$tabs = array(
		'reglages' => 'Réglages',
		'articles' => 'Articles',
		'maj'      => 'Mises à jour',
	);
	?>
	<div class="wrap">
		<h1>Publications photo <span style="font-size:13px;color:#777">v<?php echo esc_html( JCP_VERSION ); ?></span></h1>
		<nav class="nav-tab-wrapper">
			<?php foreach ( $tabs as $k => $label ) : ?>
				<a class="nav-tab <?php echo $tab === $k ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=jcp&tab=' . $k ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
		if ( 'articles' === $tab ) {
			jcp_admin_articles();
		} elseif ( 'maj' === $tab ) {
			jcp_admin_updates();
		} else {
			jcp_admin_settings();
		}
		?>
	</div>
	<?php
}

function jcp_admin_settings() {
	$o = jcp_opt();
	?>
	<form method="post" action="options.php">
		<?php settings_fields( 'jcp' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="jcp-cat">Catégorie des publications</label></th>
				<td><input id="jcp-cat" type="text" name="jcp_settings[category]" value="<?php echo esc_attr( $o['category'] ); ?>" class="regular-text">
					<p class="description">Slug de la catégorie (actuellement <code><?php echo esc_html( $o['category'] ); ?></code>, page <a href="<?php echo esc_url( jcp_category_link() ); ?>" target="_blank" rel="noopener">voir</a>).</p></td>
			</tr>
			<tr>
				<th scope="row">Légendes des quatre images</th>
				<td>
					<?php foreach ( array( 'label_bas', 'label_droite', 'label_gauche', 'label_haut' ) as $k ) : ?>
						<input type="text" name="jcp_settings[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $o[ $k ] ); ?>" style="width:110px">
					<?php endforeach; ?>
					<p class="description">Dans l’ordre d’affichage.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="jcp-max">Taille maximale des images</label></th>
				<td><input id="jcp-max" type="number" min="800" max="8000" name="jcp_settings[max_size]" value="<?php echo esc_attr( $o['max_size'] ); ?>" style="width:100px"> px
					<span style="margin-left:16px">Qualité JPEG</span> <input type="number" min="50" max="100" name="jcp_settings[quality]" value="<?php echo esc_attr( $o['quality'] ); ?>" style="width:70px">
					<p class="description">Les images ajoutées avec l’éditeur sont rééchantillonnées pour ne pas dépasser cette taille (largeur et hauteur).</p></td>
			</tr>
			<tr>
				<th scope="row">Mise en page</th>
				<td>
					<label><input type="radio" name="jcp_settings[layout]" value="liste" <?php checked( $o['layout'], 'liste' ); ?>> Liste : miniature à gauche du titre</label><br>
					<label><input type="radio" name="jcp_settings[layout]" value="galerie" <?php checked( $o['layout'], 'galerie' ); ?>> Galerie : grille de grandes vignettes, article centré avec planche des quatre directions</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="jcp-thumb">Miniatures de la liste</label></th>
				<td><input id="jcp-thumb" type="number" min="48" max="400" name="jcp_settings[thumb_px]" value="<?php echo esc_attr( $o['thumb_px'] ); ?>" style="width:80px"> px
					<label style="margin-left:16px"><input type="checkbox" name="jcp_settings[show_dates]" value="1" <?php checked( $o['show_dates'] ); ?>> Afficher la date</label></td>
			</tr>
		</table>

		<h2>Mises à jour depuis GitHub</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="jcp-token">Jeton GitHub</label></th>
				<td><input id="jcp-token" type="password" name="jcp_settings[gh_token]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $o['gh_token'] ? esc_attr( '•••••••• enregistré' ) : 'github_pat_…'; ?>">
					<?php if ( $o['gh_token'] ) : ?>
						<label style="margin-left:10px"><input type="checkbox" name="jcp_settings[gh_token_clear]" value="1"> Effacer</label>
					<?php endif; ?>
					<p class="description">Jeton « fine-grained » limité au dépôt <code>takolin-666/jan-curry-site</code>, permission <em>Contents : Read-only</em>. Laisser vide pour conserver le jeton enregistré.</p></td>
			</tr>
			<tr>
				<th scope="row"><label for="jcp-branch">Branche</label></th>
				<td><input id="jcp-branch" type="text" name="jcp_settings[gh_branch]" value="<?php echo esc_attr( $o['gh_branch'] ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th scope="row">Installation</th>
				<td><label><input type="checkbox" name="jcp_settings[auto_update]" value="1" <?php checked( $o['auto_update'] ); ?>> Installer automatiquement les nouvelles versions</label></td>
			</tr>
		</table>
		<?php submit_button(); ?>
	</form>
	<?php
}

function jcp_admin_articles() {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'category_name'  => jcp_opt( 'category' ),
			'posts_per_page' => 300,
			'fields'         => 'ids',
		)
	);
	if ( isset( $_GET['reparsed'] ) ) { // phpcs:ignore
		echo '<div class="notice notice-success"><p>Analyse relancée.</p></div>';
	}
	$ok = 0;
	ob_start();
	foreach ( $ids as $id ) {
		$imgs   = jcp_get_images( $id );
		$source = get_post_meta( $id, '_jcp_images', true ) ? 'éditeur photo' : 'contenu Divi';
		$full   = $imgs && ( $imgs['original']['id'] || $imgs['original']['url'] );
		if ( $full ) {
			$ok++;
		}
		echo '<tr><td><strong><a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $id ) ) . '</a></strong><br><span style="color:#777">' . esc_html( get_the_date( 'd.m.Y', $id ) . ' | ' . get_post_status( $id ) ) . '</span></td><td>';
		if ( $imgs ) {
			foreach ( $imgs as $k => $it ) {
				$img = jcp_img( $it, 'thumbnail', array( 'style' => 'width:44px;height:44px;object-fit:cover;display:inline-block;margin-right:4px;border-radius:3px', 'title' => jcp_slots()[ $k ] ) );
				echo $img ? $img : '<span style="display:inline-block;width:44px;height:44px;margin-right:4px;background:#eee;border-radius:3px" title="' . esc_attr( jcp_slots()[ $k ] ) . ' manquante"></span>'; // phpcs:ignore
			}
		} else {
			echo '<em>Structure non reconnue, affichage Divi conservé.</em>';
		}
		echo '</td><td>' . esc_html( $imgs ? $source : '' ) . '</td><td>' . ( $full ? '<span style="color:#2a7a2a">OK</span>' : '<span style="color:#b32d2e">À vérifier</span>' ) . '</td><td><a class="button button-small" href="' . esc_url( jcp_editor_url( $id ) ) . '">Modifier</a></td></tr>';
	}
	$rows = ob_get_clean();
	?>
	<p><?php echo (int) $ok; ?> article(s) sur <?php echo count( $ids ); ?> reconnus avec les six images. Les autres gardent l’affichage d’origine de Divi.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 12px">
		<input type="hidden" name="action" value="jcp_reparse">
		<?php wp_nonce_field( 'jcp_reparse' ); ?>
		<button class="button">Relancer l’analyse</button>
	</form>
	<table class="widefat striped">
		<thead><tr><th>Article</th><th>Principale, <?php echo esc_html( implode( ', ', array_slice( array_values( jcp_slots() ), 1, 4 ) ) ); ?>, originale</th><th>Source</th><th>État</th><th></th></tr></thead>
		<tbody><?php echo $rows; // phpcs:ignore ?></tbody>
	</table>
	<?php
}

function jcp_admin_updates() {
	$r     = JCP_Updater::remote();
	$base  = JCP_Updater::basename();
	$newer = $r['version'] && version_compare( $r['version'], JCP_VERSION, '>' );
	if ( isset( $_GET['checked'] ) ) { // phpcs:ignore
		echo '<div class="notice notice-success"><p>Vérification effectuée.</p></div>';
	}
	?>
	<table class="form-table" role="presentation">
		<tr><th>Version installée</th><td><?php echo esc_html( JCP_VERSION ); ?></td></tr>
		<tr><th>Version sur GitHub</th><td>
			<?php
			if ( $r['error'] ) {
				echo '<span style="color:#b32d2e">' . esc_html( $r['error'] ) . '</span>';
			} else {
				echo esc_html( $r['version'] . ' (branche ' . JCP_Updater::branch() . ')' );
			}
			?>
			<br><span class="description">Dernière vérification : <?php echo esc_html( wp_date( 'd.m.Y H:i', (int) $r['checked'] ) ); ?></span>
		</td></tr>
		<tr><th>Mises à jour automatiques</th><td><?php echo jcp_opt( 'auto_update' ) ? 'Activées' : 'Désactivées'; ?></td></tr>
		<tr><th>Clé de déploiement immédiat</th><td>
			<input type="text" readonly value="<?php echo esc_attr( jcp_deploy_key() ); ?>" class="regular-text code" onclick="this.select()" style="width:100%;max-width:520px">
			<p class="description">Permet d’installer une nouvelle version dès sa publication, sans attendre. À transmettre une seule fois dans le formulaire sécurisé de Claude (hôte jan-curry.ch, en-tête X-JCP-Key). Ne la publiez nulle part ailleurs.</p>
			<?php if ( isset( $_GET['newkey'] ) ) : // phpcs:ignore ?>
				<p style="color:#2a7a2a">Nouvelle clé créée. L’ancienne ne fonctionne plus.</p>
			<?php endif; ?>
		</td></tr>
		<tr><th>Dernier déploiement immédiat</th><td>
			<?php
			$last = get_option( 'jcp_last_deploy' );
			if ( is_array( $last ) ) {
				echo esc_html( wp_date( 'd.m.Y H:i', (int) $last['time'] ) . ' | ' . $last['from'] . ' vers ' . $last['to'] . ' | ' . $last['msg'] );
			} else {
				echo 'Aucun pour le moment.';
			}
			?>
		</td></tr>
	</table>
	<p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
			<input type="hidden" name="action" value="jcp_check_updates">
			<?php wp_nonce_field( 'jcp_check_updates' ); ?>
			<button class="button">Vérifier maintenant</button>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('Créer une nouvelle clé ? L’ancienne cessera de fonctionner.');">
			<input type="hidden" name="action" value="jcp_new_key">
			<?php wp_nonce_field( 'jcp_new_key' ); ?>
			<button class="button">Nouvelle clé</button>
		</form>
		<?php if ( $newer && current_user_can( 'update_plugins' ) ) : ?>
			<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $base ) ), 'upgrade-plugin_' . $base ) ); ?>">Installer la version <?php echo esc_html( $r['version'] ); ?></a>
		<?php endif; ?>
	</p>
	<?php
}

<?php
/**
 * Plugin Name:       Jan Curry Publications
 * Plugin URI:        https://jan-curry.ch/
 * Description:       Gestion des publications photo de jan-curry.ch : liste avec miniatures, mise en page fixe des articles (image principale, quatre directions, photo originale), navigation entre articles et éditeur simplifié pour les personnes connectées.
 * Version:           1.5.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            David Jan
 * Text Domain:       jan-curry-publications
 * Update URI:        https://github.com/takolin-666/jan-curry-site
 *
 * Shortcodes (facultatifs, à placer dans un module Code ou Texte de Divi) :
 *   [jcp_ajouter]                        Zone « Ajouter un article » (visible seulement par les personnes connectées autorisées).
 *   [jcp_grille nombre="6" colonnes="3"] Grille des dernières publications (miniature de l'image principale).
 *
 * Fonctionnement :
 *   La page de catégorie (slug « pub » par défaut) et les articles de cette catégorie sont affichés
 *   avec les gabarits de l'extension, à l'intérieur de l'en-tête et du pied de page du thème.
 *   L'éditeur est accessible à l'adresse /?jcp_editor=new (ou /?jcp_editor=ID pour modifier).
 */

defined( 'ABSPATH' ) || exit;

define( 'JCP_VERSION', '1.5.0' );
define( 'JCP_FILE', __FILE__ );
define( 'JCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'JCP_URL', plugin_dir_url( __FILE__ ) );

require_once JCP_DIR . 'includes/class-jcp-updater.php';
require_once JCP_DIR . 'includes/admin.php';
require_once JCP_DIR . 'includes/deploy.php';

/* -------------------------------------------------------------------------
 * Réglages
 * ---------------------------------------------------------------------- */

function jcp_defaults() {
	return array(
		'category'        => 'pub',
		'label_bas'       => 'Bas',
		'label_droite'    => 'Droite',
		'label_gauche'    => 'Gauche',
		'label_haut'      => 'Haut',
		'max_size'        => 2500,
		'quality'         => 90,
		'thumb_px'        => 120,
		'show_dates'      => 1,
		'layout'          => 'galerie',
		'gh_token'        => '',
		'gh_branch'       => 'main',
		'auto_update'     => 1,
	);
}

function jcp_opt( $key = null ) {
	static $opts = null;
	if ( null === $opts ) {
		$saved = get_option( 'jcp_settings', array() );
		$opts  = wp_parse_args( is_array( $saved ) ? $saved : array(), jcp_defaults() );
	}
	if ( null === $key ) {
		return $opts;
	}
	return isset( $opts[ $key ] ) ? $opts[ $key ] : null;
}

/** Les six emplacements, dans l'ordre d'affichage. */
function jcp_slots() {
	return array(
		'main'     => 'Image principale',
		'bas'      => jcp_opt( 'label_bas' ),
		'droite'   => jcp_opt( 'label_droite' ),
		'gauche'   => jcp_opt( 'label_gauche' ),
		'haut'     => jcp_opt( 'label_haut' ),
		'original' => 'Photo originale',
	);
}

function jcp_direction_keys() {
	return array( 'bas', 'droite', 'gauche', 'haut' );
}

register_activation_hook( __FILE__, 'jcp_activate' );
function jcp_activate() {
	if ( false === get_option( 'jcp_settings' ) ) {
		add_option( 'jcp_settings', jcp_defaults(), '', false );
	}
}

/** Migrations ponctuelles lors des mises à jour. */
add_action( 'init', 'jcp_maybe_migrate', 1 );
function jcp_maybe_migrate() {
	$done = (int) get_option( 'jcp_db_version', 0 );
	if ( $done >= 130 ) {
		return;
	}
	// 1.3.0 : la mise en page Galerie devient celle du site.
	$opts = get_option( 'jcp_settings', array() );
	$opts = is_array( $opts ) ? $opts : array();
	$opts['layout'] = 'galerie';
	update_option( 'jcp_settings', $opts, false );
	update_option( 'jcp_db_version', 130, false );
}

/* -------------------------------------------------------------------------
 * Droits
 * ---------------------------------------------------------------------- */

function jcp_user_can_add() {
	return is_user_logged_in() && current_user_can( 'edit_posts' ) && current_user_can( 'upload_files' );
}

function jcp_user_can_edit( $post_id ) {
	return is_user_logged_in() && current_user_can( 'edit_post', $post_id ) && current_user_can( 'upload_files' );
}

function jcp_editor_url( $post_id = 0 ) {
	return add_query_arg( 'jcp_editor', $post_id ? (int) $post_id : 'new', home_url( '/' ) );
}

function jcp_category_link() {
	$term = get_term_by( 'slug', jcp_opt( 'category' ), 'category' );
	return $term ? get_term_link( $term ) : home_url( '/' );
}

function jcp_in_category( $post ) {
	$post = get_post( $post );
	return $post && 'post' === $post->post_type && has_term( jcp_opt( 'category' ), 'category', $post );
}

/* -------------------------------------------------------------------------
 * Lecture des images d'un article
 * ---------------------------------------------------------------------- */

/**
 * Retourne les six emplacements d'un article (main, bas, droite, gauche, haut, original),
 * chacun sous la forme array( 'id' => int, 'url' => string ), ou null si la structure
 * n'est pas reconnue.
 */
function jcp_get_images( $post_id ) {
	$meta = get_post_meta( $post_id, '_jcp_images', true );
	if ( is_array( $meta ) && ! empty( $meta['main'] ) ) {
		$out = array();
		foreach ( array_keys( jcp_slots() ) as $k ) {
			$id        = isset( $meta[ $k ] ) ? (int) $meta[ $k ] : 0;
			$out[ $k ] = array(
				'id'  => $id,
				'url' => $id ? (string) wp_get_attachment_url( $id ) : '',
			);
		}
		return $out;
	}
	return jcp_parsed_images( $post_id );
}

/** Analyse du contenu des anciens articles, avec cache dans une méta. */
function jcp_parsed_images( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return null;
	}
	$hash  = md5( $post->post_content );
	$cache = get_post_meta( $post_id, '_jcp_parsed', true );
	if ( is_array( $cache ) && isset( $cache['h'], $cache['items'] ) && $cache['h'] === $hash && 3 === (int) ( $cache['v'] ?? 0 ) ) {
		$items = $cache['items'];
	} else {
		$items = jcp_parse_content( $post->post_content );
		update_post_meta( $post_id, '_jcp_parsed', array( 'h' => $hash, 'v' => 3, 'items' => $items ) );
	}
	return jcp_map_items( $items );
}

/** Répartit une liste ordonnée d'images dans les six emplacements. */
function jcp_map_items( $items ) {
	$n = is_array( $items ) ? count( $items ) : 0;
	if ( $n < 5 ) {
		return null;
	}
	$empty = array( 'id' => 0, 'url' => '' );
	return array(
		'main'     => $items[0],
		'bas'      => $items[1],
		'droite'   => $items[2],
		'gauche'   => $items[3],
		'haut'     => $items[4],
		'original' => $n >= 6 ? $items[ $n - 1 ] : $empty,
	);
}

/** Détecte les images d'un contenu (balises img, modules Divi, galeries), dans l'ordre. */
function jcp_parse_content( $content ) {
	$found = array();

	if ( preg_match_all( '/<img\b[^>]*>/i', $content, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[0] as $hit ) {
			$tag = $hit[0];
			$id  = preg_match( '/wp-image-(\d+)/', $tag, $mm ) ? (int) $mm[1] : 0;
			$src = preg_match( '/\ssrc\s*=\s*(["\'])(.*?)\1/i', $tag, $mm ) ? $mm[2] : '';
			$found[] = array( 'pos' => $hit[1], 'id' => $id, 'url' => $src );
		}
	}

	if ( preg_match_all( '/\[et_pb_(?:fullwidth_)?image\b([^\]]*)\]/i', $content, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[1] as $i => $hit ) {
			if ( preg_match( '/\ssrc\s*=\s*"([^"]+)"/i', ' ' . $hit[0], $mm ) && preg_match( '#^(https?:)?/#', $mm[1] ) ) {
				$found[] = array( 'pos' => $m[0][ $i ][1], 'id' => 0, 'url' => $mm[1] );
			}
		}
	}

	if ( preg_match_all( '/\[(?:et_pb_gallery|gallery)\b[^\]]*?\s(?:gallery_ids|ids)\s*=\s*"([\d,\s]+)"/i', $content, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[1] as $i => $hit ) {
			$ids = array_filter( array_map( 'intval', explode( ',', $hit[0] ) ) );
			$j   = 0;
			foreach ( $ids as $gid ) {
				$found[] = array( 'pos' => $m[0][ $i ][1] + ( $j++ ) / 100, 'id' => $gid, 'url' => '' );
			}
		}
	}

	// Divi 5 : modules enregistrés comme blocs, attributs en JSON.
	if ( preg_match_all( '/<!--\s+wp:divi\/(?:image|fullwidth-image)\s+(\{.*?\})\s+\/?-->/s', $content, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[1] as $i => $hit ) {
			$attrs = json_decode( $hit[0], true );
			$pair  = is_array( $attrs ) ? jcp_find_src_in_array( $attrs ) : null;
			if ( $pair ) {
				$found[] = array( 'pos' => $m[0][ $i ][1], 'id' => $pair['id'], 'url' => $pair['url'] );
			}
		}
	}
	if ( preg_match_all( '/<!--\s+wp:divi\/gallery\s+(\{.*?\})\s+\/?-->/s', $content, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[1] as $i => $hit ) {
			if ( preg_match( '/"galleryIds"\s*:\s*\{.*?"value"\s*:\s*"([\d,\s]+)"/s', $hit[0], $mm ) || preg_match( '/"(?:gallery_ids|ids)"\s*:\s*"([\d,\s]+)"/', $hit[0], $mm ) ) {
				$j = 0;
				foreach ( array_filter( array_map( 'intval', explode( ',', $mm[1] ) ) ) as $gid ) {
					$found[] = array( 'pos' => $m[0][ $i ][1] + ( $j++ ) / 100, 'id' => $gid, 'url' => '' );
				}
			}
		}
	}

	usort(
		$found,
		function ( $a, $b ) {
			return $a['pos'] <=> $b['pos'];
		}
	);

	$items = array();
	$last  = '';
	foreach ( $found as $f ) {
		$id  = (int) $f['id'];
		$url = html_entity_decode( (string) $f['url'] );
		if ( ! $id && $url ) {
			$id = jcp_url_to_id( $url );
		}
		if ( $id && ! wp_attachment_is_image( $id ) ) {
			$id = 0;
		}
		if ( $id ) {
			$url = (string) wp_get_attachment_url( $id );
		}
		if ( ! $id && ! $url ) {
			continue;
		}
		$key = $id ? 'id' . $id : $url;
		if ( $key === $last ) {
			continue;
		}
		$last    = $key;
		$items[] = array( 'id' => $id, 'url' => $url );
	}
	return $items;
}

/** Cherche la première paire src / id dans les attributs JSON d'un module Divi 5. */
function jcp_find_src_in_array( $arr ) {
	if ( isset( $arr['src'] ) && is_string( $arr['src'] ) && preg_match( '#^(https?:)?/#', $arr['src'] ) ) {
		return array(
			'url' => $arr['src'],
			'id'  => isset( $arr['id'] ) ? (int) $arr['id'] : 0,
		);
	}
	foreach ( $arr as $v ) {
		if ( is_array( $v ) ) {
			$r = jcp_find_src_in_array( $v );
			if ( $r ) {
				return $r;
			}
		}
	}
	return null;
}

function jcp_url_to_id( $url ) {
	$url = preg_replace( '/[?#].*$/', '', $url );
	if ( 0 === strpos( $url, '//' ) ) {
		$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
	} elseif ( 0 === strpos( $url, '/' ) ) {
		$url = home_url( $url );
	}
	$id  = attachment_url_to_postid( $url );
	if ( $id ) {
		return $id;
	}
	$base = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $url );
	if ( $base !== $url ) {
		$id = attachment_url_to_postid( $base );
		if ( $id ) {
			return $id;
		}
	}
	return attachment_url_to_postid( preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $base ) );
}

/* -------------------------------------------------------------------------
 * Aides d'affichage
 * ---------------------------------------------------------------------- */

function jcp_img( $item, $size, $attrs = array() ) {
	if ( empty( $item ) ) {
		return '';
	}
	if ( ! empty( $item['id'] ) && wp_attachment_is_image( $item['id'] ) ) {
		return wp_get_attachment_image( $item['id'], $size, false, $attrs );
	}
	if ( ! empty( $item['url'] ) ) {
		return sprintf(
			'<img src="%s" alt="%s" loading="lazy" decoding="async">',
			esc_url( $item['url'] ),
			esc_attr( isset( $attrs['alt'] ) ? $attrs['alt'] : '' )
		);
	}
	return '';
}

function jcp_full_url( $item ) {
	if ( ! empty( $item['id'] ) ) {
		$u = wp_get_attachment_image_url( $item['id'], '2048x2048' );
		if ( ! $u ) {
			$u = wp_get_attachment_image_url( $item['id'], 'full' );
		}
		if ( $u ) {
			return $u;
		}
	}
	return isset( $item['url'] ) ? $item['url'] : '';
}

/** Miniature de l'image principale d'un article (repli : image mise en avant). */
function jcp_thumb_html( $post_id, $size = 'medium', $sizes_attr = '120px' ) {
	$imgs  = jcp_get_images( $post_id );
	$attrs = array(
		'alt'     => get_the_title( $post_id ),
		'sizes'   => $sizes_attr,
		'loading' => 'lazy',
	);
	if ( $imgs && ( $imgs['main']['id'] || $imgs['main']['url'] ) ) {
		return jcp_img( $imgs['main'], $size, $attrs );
	}
	if ( has_post_thumbnail( $post_id ) ) {
		return get_the_post_thumbnail( $post_id, $size, $attrs );
	}
	$post  = get_post( $post_id );
	$items = $post ? jcp_parse_content( $post->post_content ) : array();
	return $items ? jcp_img( $items[0], $size, $attrs ) : '';
}

function jcp_pencil_svg() {
	return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>';
}

function jcp_render_add_zone( $echo = true ) {
	if ( ! jcp_user_can_add() ) {
		return '';
	}
	ob_start();
	?>
	<div class="jcp jcp-addwrap">
		<a class="jcp-add" href="<?php echo esc_url( jcp_editor_url() ); ?>">
			<span class="jcp-add-plus" aria-hidden="true">+</span>
			<span class="jcp-add-text">Ajouter un article</span>
		</a>
		<?php
		$drafts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'draft', 'pending', 'future' ),
				'category_name'  => jcp_opt( 'category' ),
				'posts_per_page' => 10,
				'author'         => current_user_can( 'edit_others_posts' ) ? '' : get_current_user_id(),
			)
		);
		if ( $drafts ) :
			?>
			<div class="jcp-drafts">
				<span class="jcp-drafts-title">Non publiés</span>
				<?php foreach ( $drafts as $d ) : ?>
					<a class="jcp-draft" href="<?php echo esc_url( jcp_editor_url( $d->ID ) ); ?>">
						<?php echo jcp_pencil_svg(); // phpcs:ignore ?>
						<span><?php echo esc_html( get_the_title( $d ) ? get_the_title( $d ) : 'Sans titre' ); ?></span>
						<em><?php echo esc_html( 'future' === $d->post_status ? 'programmé' : 'brouillon' ); ?></em>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
	$html = ob_get_clean();
	if ( $echo ) {
		echo $html; // phpcs:ignore
	}
	return $html;
}

function jcp_render_item( $post ) {
	$post = get_post( $post );
	$link = get_permalink( $post );
	?>
	<article id="post-<?php echo (int) $post->ID; ?>" class="jcp-item">
		<a class="jcp-thumb" href="<?php echo esc_url( $link ); ?>" tabindex="-1" aria-hidden="true">
			<?php echo 'galerie' === jcp_opt( 'layout' ) ? jcp_thumb_html( $post->ID, 'medium_large', '(max-width: 600px) 50vw, 360px' ) : jcp_thumb_html( $post->ID, 'medium', (int) jcp_opt( 'thumb_px' ) . 'px' ); // phpcs:ignore ?>
		</a>
		<div class="jcp-item-body">
			<h2 class="jcp-item-title"><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></h2>
			<?php if ( jcp_opt( 'show_dates' ) ) : ?>
				<time class="jcp-date" datetime="<?php echo esc_attr( get_the_date( 'c', $post ) ); ?>"><?php echo esc_html( get_the_date( 'd.m.Y', $post ) ); ?></time>
			<?php endif; ?>
		</div>
		<?php if ( jcp_user_can_edit( $post->ID ) ) : ?>
			<a class="jcp-edit" href="<?php echo esc_url( jcp_editor_url( $post->ID ) ); ?>" title="Modifier cet article" aria-label="Modifier « <?php echo esc_attr( get_the_title( $post ) ); ?> »">
				<?php echo jcp_pencil_svg(); // phpcs:ignore ?>
			</a>
		<?php endif; ?>
	</article>
	<?php
}

/** Article adjacent dans la catégorie. $older = true pour le plus ancien. */
function jcp_adjacent( $post, $older ) {
	$post = get_post( $post );
	$q    = new WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'category_name'       => jcp_opt( 'category' ),
			'posts_per_page'      => 1,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'post__not_in'        => array( $post->ID ),
			'orderby'             => array( 'date' => $older ? 'DESC' : 'ASC', 'ID' => $older ? 'DESC' : 'ASC' ),
			'date_query'          => array(
				array(
					( $older ? 'before' : 'after' ) => $post->post_date,
					'inclusive'                     => false,
				),
			),
		)
	);
	return $q->posts ? $q->posts[0] : null;
}

function jcp_render_nav( $post ) {
	$prev = jcp_adjacent( $post, true );
	$next = jcp_adjacent( $post, false );
	if ( ! $prev && ! $next ) {
		return;
	}
	echo '<nav class="jcp-nav" aria-label="Navigation entre les articles">';
	foreach ( array( 'prev' => $prev, 'next' => $next ) as $dir => $p ) {
		if ( ! $p ) {
			echo '<span class="jcp-nav-empty"></span>';
			continue;
		}
		printf(
			'<a class="jcp-nav-link jcp-nav-%1$s" href="%2$s" rel="%3$s" data-jcp-nav="%1$s"><span class="jcp-nav-thumb">%4$s</span><span class="jcp-nav-text"><span class="jcp-nav-label">%5$s</span><span class="jcp-nav-title">%6$s</span></span></a>',
			esc_attr( $dir ),
			esc_url( get_permalink( $p ) ),
			'prev' === $dir ? 'prev' : 'next',
			jcp_thumb_html( $p->ID, 'thumbnail', '64px' ), // phpcs:ignore
			'prev' === $dir ? '&lsaquo; Article précédent' : 'Article suivant &rsaquo;',
			esc_html( get_the_title( $p ) )
		);
	}
	echo '</nav>';
}

/* -------------------------------------------------------------------------
 * Gabarits
 * ---------------------------------------------------------------------- */

$GLOBALS['jcp_context'] = '';

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'jcp_editor';
	return $vars;
} );

add_filter( 'template_include', 'jcp_template_include', 999 );
function jcp_template_include( $template ) {
	if ( '' !== (string) get_query_var( 'jcp_editor' ) ) {
		$GLOBALS['jcp_context'] = 'editor';
		return JCP_DIR . 'templates/editor.php';
	}
	if ( is_category( jcp_opt( 'category' ) ) ) {
		$GLOBALS['jcp_context'] = 'archive';
		return JCP_DIR . 'templates/archive.php';
	}
	if ( is_singular( 'post' ) ) {
		$post = get_queried_object();
		if ( $post && jcp_in_category( $post ) && jcp_get_images( $post->ID ) ) {
			$GLOBALS['jcp_context'] = 'single';
			return JCP_DIR . 'templates/single.php';
		}
	}
	return $template;
}

/** Accès à l'éditeur : connexion obligatoire et droits vérifiés avant tout affichage. */
add_action( 'template_redirect', function () {
	$v = (string) get_query_var( 'jcp_editor' );
	if ( '' === $v ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		auth_redirect();
	}
	if ( 'new' === $v ) {
		$ok = jcp_user_can_add();
	} else {
		$p  = get_post( (int) $v );
		$ok = $p && 'post' === $p->post_type && 'trash' !== $p->post_status && jcp_user_can_edit( $p->ID );
	}
	if ( ! $ok ) {
		wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires pour cette page.', 'jan-curry-publications' ), 403 );
	}
	nocache_headers();
}, 1 );

add_filter( 'pre_get_document_title', function ( $title ) {
	$v = (string) get_query_var( 'jcp_editor' );
	if ( '' === $v ) {
		return $title;
	}
	return ( 'new' === $v ? 'Ajouter un article' : 'Modifier un article' ) . ' | ' . get_bloginfo( 'name' );
} );

add_filter( 'body_class', function ( $classes ) {
	$ctx = $GLOBALS['jcp_context'];
	if ( ! $ctx ) {
		return $classes;
	}
	// Préfixe distinct des classes du contenu pour ne jamais contraindre la largeur du body.
	$classes   = array_diff( $classes, array( 'et_right_sidebar', 'et_left_sidebar', 'et_pb_pagebuilder_layout' ) );
	$classes[] = 'jcp-ctx-' . $ctx;
	$classes[] = 'et_full_width_page';
	$classes[] = 'et_no_sidebar';
	$classes[] = 'jcp-nosidebar';
	$classes[] = 'jcp-layout-' . ( 'galerie' === jcp_opt( 'layout' ) ? 'galerie' : 'liste' );
	return array_values( array_unique( $classes ) );
}, 99 );

/** Pas d'extrait automatique (sinon les légendes Bas, Droite... apparaissent dans les widgets). */
add_filter( 'get_the_excerpt', function ( $excerpt, $post = null ) {
	$post = get_post( $post );
	if ( $post && '' === trim( (string) $post->post_excerpt ) && get_post_meta( $post->ID, '_jcp_images', true ) ) {
		return '';
	}
	return $excerpt;
}, 20, 2 );

/** Divi affiche parfois l'image mise en avant en double : on la masque dans nos gabarits. */
add_filter( 'post_thumbnail_html', function ( $html, $post_id ) {
	if ( 'single' === $GLOBALS['jcp_context'] && in_the_loop() && (int) get_queried_object_id() === (int) $post_id ) {
		return '';
	}
	return $html;
}, 10, 2 );

/* -------------------------------------------------------------------------
 * Ressources
 * ---------------------------------------------------------------------- */

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'jcp-front', JCP_URL . 'assets/front.css', array(), JCP_VERSION );
	wp_register_script( 'jcp-front', JCP_URL . 'assets/front.js', array(), JCP_VERSION, true );
	wp_register_script( 'jcp-infinite', JCP_URL . 'assets/infinite.js', array(), JCP_VERSION, true );
	wp_register_script( 'jcp-editor', JCP_URL . 'assets/editor.js', array(), JCP_VERSION, true );

	$ctx = $GLOBALS['jcp_context'];
	if ( $ctx || jcp_page_has_shortcode() ) {
		wp_enqueue_style( 'jcp-front' );
		wp_add_inline_style( 'jcp-front', '.jcp{--jcp-thumb:' . (int) jcp_opt( 'thumb_px' ) . 'px}' );
	}
	if ( 'single' === $ctx ) {
		wp_enqueue_script( 'jcp-front' );
	}
	if ( 'archive' === $ctx ) {
		wp_enqueue_script( 'jcp-infinite' );
	}
	if ( 'editor' === $ctx ) {
		wp_enqueue_script( 'jcp-editor' );
		wp_localize_script(
			'jcp-editor',
			'JCP',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'jcp_upload' ),
				'maxUpload' => (int) wp_max_upload_size(),
				'maxDim'    => (int) jcp_opt( 'max_size' ),
				'slots'     => jcp_slots(),
				'keywords'  => array(
					'bas'      => array( 'bas', 'bottom', 'down' ),
					'droite'   => array( 'droite', 'right' ),
					'gauche'   => array( 'gauche', 'left' ),
					'haut'     => array( 'haut', 'top', 'up' ),
					'original' => array( 'orig', 'base', 'source' ),
					'main'     => array( 'princ', 'main' ),
				),
			)
		);
	}
} );

function jcp_page_has_shortcode() {
	$p = get_post();
	return $p && is_singular() && ( has_shortcode( $p->post_content, 'jcp_ajouter' ) || has_shortcode( $p->post_content, 'jcp_grille' ) );
}

/* -------------------------------------------------------------------------
 * Shortcodes
 * ---------------------------------------------------------------------- */

add_shortcode( 'jcp_ajouter', function () {
	wp_enqueue_style( 'jcp-front' );
	return jcp_render_add_zone( false );
} );

add_shortcode( 'jcp_grille', function ( $atts ) {
	$a = shortcode_atts( array( 'nombre' => 6, 'colonnes' => 3 ), $atts, 'jcp_grille' );
	wp_enqueue_style( 'jcp-front' );
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'category_name'  => jcp_opt( 'category' ),
			'posts_per_page' => max( 1, min( 48, (int) $a['nombre'] ) ),
		)
	);
	if ( ! $posts ) {
		return '';
	}
	$cols = max( 1, min( 6, (int) $a['colonnes'] ) );
	$out  = '<div class="jcp jcp-grid" style="--jcp-cols:' . $cols . '">';
	foreach ( $posts as $p ) {
		$out .= sprintf(
			'<a class="jcp-grid-item" href="%s"><span class="jcp-grid-img">%s</span><span class="jcp-grid-title">%s</span></a>',
			esc_url( get_permalink( $p ) ),
			jcp_thumb_html( $p->ID, 'medium_large', '(max-width: 600px) 50vw, 33vw' ),
			esc_html( get_the_title( $p ) )
		);
	}
	return $out . '</div>';
} );

/* -------------------------------------------------------------------------
 * Téléversement d'une image (AJAX), avec rééchantillonnage
 * ---------------------------------------------------------------------- */

add_action( 'wp_ajax_jcp_upload', 'jcp_ajax_upload' );
function jcp_ajax_upload() {
	check_ajax_referer( 'jcp_upload', 'nonce' );
	if ( ! jcp_user_can_add() ) {
		wp_send_json_error( array( 'message' => 'Droits insuffisants.' ), 403 );
	}
	if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
		wp_send_json_error( array( 'message' => 'Aucun fichier reçu.' ), 400 );
	}
	$file = $_FILES['file']; // phpcs:ignore
	if ( ! empty( $file['error'] ) ) {
		$msg = in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true )
			? 'Fichier trop lourd pour le serveur.'
			: 'Erreur de téléversement (' . (int) $file['error'] . ').';
		wp_send_json_error( array( 'message' => $msg ), 400 );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$name  = sanitize_file_name( wp_unslash( $file['name'] ) );
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $name );
	$types = array( 'image/jpeg', 'image/png', 'image/webp' );
	if ( empty( $check['type'] ) || ! in_array( $check['type'], $types, true ) ) {
		wp_send_json_error( array( 'message' => 'Format refusé. Utiliser du JPEG, PNG ou WebP.' ), 400 );
	}
	if ( ! empty( $check['proper_filename'] ) ) {
		$name = $check['proper_filename'];
	}

	$max     = max( 300, (int) jcp_opt( 'max_size' ) );
	$tmp     = '';
	$resized = false;
	$editor  = wp_get_image_editor( $file['tmp_name'] );
	if ( ! is_wp_error( $editor ) ) {
		$size = $editor->get_size();
		if ( $size['width'] > $max || $size['height'] > $max ) {
			if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
				$editor->maybe_exif_rotate();
			}
			$editor->set_quality( max( 50, min( 100, (int) jcp_opt( 'quality' ) ) ) );
			$r = $editor->resize( $max, $max, false );
			if ( ! is_wp_error( $r ) ) {
				$ext   = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
				$base  = wp_tempnam( 'jcp' );
				$dest  = $base . '.' . ( $ext ? $ext : 'jpg' );
				$saved = $editor->save( $dest, $check['type'] );
				if ( file_exists( $base ) ) {
					wp_delete_file( $base );
				}
				if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
					$tmp     = $saved['path'];
					$resized = true;
				}
			}
		}
	}

	add_filter( 'big_image_size_threshold', '__return_false', 99 );
	$title = preg_replace( '/\.[^.]+$/', '', $name );
	if ( $resized ) {
		$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), 0, null, array( 'post_title' => $title ) );
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	} else {
		$id = media_handle_upload( 'file', 0, array( 'post_title' => $title ), array( 'test_form' => false ) );
	}
	remove_filter( 'big_image_size_threshold', '__return_false', 99 );

	if ( is_wp_error( $id ) ) {
		wp_send_json_error( array( 'message' => $id->get_error_message() ), 500 );
	}
	$meta = wp_get_attachment_metadata( $id );
	wp_send_json_success(
		array(
			'id'      => (int) $id,
			'thumb'   => wp_get_attachment_image_url( $id, 'medium_large' ),
			'width'   => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height'  => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			'resized' => $resized,
		)
	);
}

/* -------------------------------------------------------------------------
 * Enregistrement et suppression
 * ---------------------------------------------------------------------- */

add_action( 'admin_post_jcp_save', 'jcp_handle_save' );
function jcp_handle_save() {
	if ( ! isset( $_POST['jcp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jcp_nonce'] ) ), 'jcp_save' ) ) {
		wp_die( 'Lien expiré. Recharger la page.', 403 );
	}
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	if ( $post_id ) {
		$existing = get_post( $post_id );
		if ( ! $existing || 'post' !== $existing->post_type || ! jcp_user_can_edit( $post_id ) ) {
			wp_die( 'Droits insuffisants.', 403 );
		}
	} elseif ( ! jcp_user_can_add() ) {
		wp_die( 'Droits insuffisants.', 403 );
	}

	$title = isset( $_POST['jcp_title'] ) ? sanitize_text_field( wp_unslash( $_POST['jcp_title'] ) ) : '';
	$want  = isset( $_POST['jcp_status'] ) && 'draft' === $_POST['jcp_status'] ? 'draft' : 'publish';
	if ( 'publish' === $want && ! current_user_can( $post_id ? 'publish_post' : 'publish_posts', $post_id ) && ! current_user_can( 'publish_posts' ) ) {
		$want = 'pending';
	}
	$date = isset( $_POST['jcp_date'] ) ? sanitize_text_field( wp_unslash( $_POST['jcp_date'] ) ) : '';

	$raw  = isset( $_POST['jcp_img'] ) && is_array( $_POST['jcp_img'] ) ? wp_unslash( $_POST['jcp_img'] ) : array(); // phpcs:ignore
	$imgs = array();
	foreach ( array_keys( jcp_slots() ) as $k ) {
		$id         = isset( $raw[ $k ] ) ? absint( $raw[ $k ] ) : 0;
		$imgs[ $k ] = ( $id && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) ) ? $id : 0;
	}

	$errors = array();
	if ( '' === $title ) {
		$errors[] = 'Le titre est obligatoire.';
	}
	if ( ! $imgs['main'] ) {
		$errors[] = 'L’image principale est obligatoire.';
	}
	if ( 'draft' !== $want ) {
		foreach ( jcp_slots() as $k => $label ) {
			if ( ! $imgs[ $k ] ) {
				$errors[] = 'Image manquante : ' . $label . '.';
			}
		}
	}
	if ( $errors ) {
		set_transient( 'jcp_form_' . get_current_user_id(), array( 'title' => $title, 'imgs' => $imgs, 'date' => $date, 'errors' => $errors ), 15 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'jcp_err', 1, jcp_editor_url( $post_id ) ) );
		exit;
	}

	$postarr = array(
		'post_type'    => 'post',
		'post_title'   => $title,
		'post_content' => jcp_build_content( $imgs ),
		'post_status'  => $want,
	);
	if ( $date && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		$time = $post_id ? get_post_time( 'H:i:s', false, $post_id ) : current_time( 'H:i:s' );
		$full = $date . ' ' . $time;
		if ( ! $post_id || get_post_time( 'Y-m-d', false, $post_id ) !== $date ) {
			$postarr['post_date']     = $full;
			$postarr['post_date_gmt'] = get_gmt_from_date( $full );
			$postarr['edit_date']     = true;
		}
	}

	if ( $post_id ) {
		$postarr['ID'] = $post_id;
		if ( 'on' === get_post_meta( $post_id, '_et_pb_use_builder', true ) || ! get_post_meta( $post_id, '_jcp_images', true ) ) {
			if ( ! get_post_meta( $post_id, '_jcp_legacy_content', true ) ) {
				update_post_meta( $post_id, '_jcp_legacy_content', wp_slash( get_post_field( 'post_content', $post_id, 'raw' ) ) );
			}
		}
		$result = wp_update_post( wp_slash( $postarr ), true );
	} else {
		$result = wp_insert_post( wp_slash( $postarr ), true );
	}
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ) );
	}
	$post_id = (int) $result;

	$term = get_term_by( 'slug', jcp_opt( 'category' ), 'category' );
	if ( $term ) {
		$cats = wp_get_post_categories( $post_id );
		$cats = array_diff( $cats, array( (int) get_option( 'default_category' ) ) );
		$cats[] = (int) $term->term_id;
		wp_set_post_categories( $post_id, array_unique( $cats ) );
	}

	update_post_meta( $post_id, '_jcp_images', $imgs );
	update_post_meta( $post_id, '_et_pb_use_builder', 'off' );
	delete_post_meta( $post_id, '_jcp_parsed' );
	set_post_thumbnail( $post_id, $imgs['main'] );

	foreach ( $imgs as $k => $id ) {
		if ( $id && ! wp_get_post_parent_id( $id ) ) {
			wp_update_post( array( 'ID' => $id, 'post_parent' => $post_id ) );
		}
		if ( $id && current_user_can( 'edit_post', $id ) ) {
			$alt = trim( $title . ( 'main' === $k ? '' : ' | ' . jcp_slots()[ $k ] ) );
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
	}

	delete_transient( 'jcp_form_' . get_current_user_id() );
	$target = 'publish' === get_post_status( $post_id ) ? get_permalink( $post_id ) : add_query_arg( 'jcp_saved', 1, jcp_editor_url( $post_id ) );
	wp_safe_redirect( $target );
	exit;
}

function jcp_build_content( $imgs ) {
	$html = '';
	foreach ( jcp_slots() as $k => $label ) {
		$id = isset( $imgs[ $k ] ) ? (int) $imgs[ $k ] : 0;
		if ( ! $id ) {
			continue;
		}
		$src   = wp_get_attachment_image_url( $id, 'main' === $k || 'original' === $k ? 'large' : 'medium' );
		$html .= sprintf(
			"<figure class=\"jcp-%s\"><img class=\"wp-image-%d\" src=\"%s\" alt=\"%s\" />%s</figure>\n",
			esc_attr( $k ),
			$id,
			esc_url( $src ),
			esc_attr( $label ),
			''
		);
	}
	return $html;
}

add_action( 'admin_post_jcp_trash', function () {
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	if ( ! $post_id || ! isset( $_POST['jcp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jcp_nonce'] ) ), 'jcp_trash_' . $post_id ) ) {
		wp_die( 'Lien expiré. Recharger la page.', 403 );
	}
	if ( 'post' !== get_post_type( $post_id ) || ! current_user_can( 'delete_post', $post_id ) ) {
		wp_die( 'Droits insuffisants.', 403 );
	}
	wp_trash_post( $post_id );
	wp_safe_redirect( jcp_category_link() );
	exit;
} );

/* -------------------------------------------------------------------------
 * Raccourcis dans la barre d'administration et la liste des articles
 * ---------------------------------------------------------------------- */

add_action( 'admin_bar_menu', function ( $bar ) {
	if ( is_admin() ) {
		return;
	}
	if ( is_singular( 'post' ) && jcp_in_category( get_queried_object() ) && jcp_user_can_edit( get_queried_object_id() ) ) {
		$bar->add_node( array( 'id' => 'jcp-edit', 'title' => 'Modifier (éditeur photo)', 'href' => jcp_editor_url( get_queried_object_id() ) ) );
	}
	if ( jcp_user_can_add() ) {
		$bar->add_node( array( 'id' => 'jcp-new', 'parent' => 'new-content', 'title' => 'Publication photo', 'href' => jcp_editor_url() ) );
	}
}, 80 );

add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( jcp_in_category( $post ) && jcp_user_can_edit( $post->ID ) ) {
		$actions['jcp'] = '<a href="' . esc_url( jcp_editor_url( $post->ID ) ) . '">Éditeur photo</a>';
	}
	return $actions;
}, 10, 2 );

JCP_Updater::init();

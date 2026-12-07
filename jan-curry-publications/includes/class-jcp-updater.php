<?php
/**
 * Mises à jour de l'extension depuis le dépôt GitHub privé takolin-666/jan-curry-site.
 *
 * L'extension lit la version du fichier principal sur la branche choisie (main par défaut).
 * Si elle est plus récente, WordPress propose la mise à jour (ou l'installe tout seul si
 * les mises à jour automatiques sont activées dans les réglages).
 * Un jeton GitHub (lecture seule du contenu du dépôt) est nécessaire car le dépôt est privé.
 */

defined( 'ABSPATH' ) || exit;

class JCP_Updater {

	const OWNER = 'takolin-666';
	const REPO  = 'jan-curry-site';
	const DIR   = 'jan-curry-publications';
	const SLUG  = 'jan-curry-publications';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'source' ), 10, 4 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto' ), 20, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 2 );
	}

	public static function basename() {
		return plugin_basename( JCP_FILE );
	}

	public static function branch() {
		$b = (string) jcp_opt( 'gh_branch' );
		return '' !== $b ? $b : 'main';
	}

	private static function headers( $accept = 'application/vnd.github+json' ) {
		$h     = array(
			'Accept'               => $accept,
			'User-Agent'           => 'jcp-updater',
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		$token = (string) jcp_opt( 'gh_token' );
		if ( '' !== $token ) {
			$h['Authorization'] = 'Bearer ' . $token;
		}
		return $h;
	}

	/** Version disponible sur GitHub, mise en cache 6 heures. */
	public static function remote( $force = false ) {
		$cached = get_site_transient( 'jcp_remote' );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$url  = sprintf(
			'https://api.github.com/repos/%s/%s/contents/%s/%s.php?ref=%s',
			self::OWNER,
			self::REPO,
			self::DIR,
			self::SLUG,
			rawurlencode( self::branch() )
		);
		$res  = wp_remote_get( $url, array( 'headers' => self::headers( 'application/vnd.github.raw' ), 'timeout' => 15 ) );
		$data = array( 'version' => '', 'error' => '', 'checked' => time() );
		if ( is_wp_error( $res ) ) {
			$data['error'] = $res->get_error_message();
		} else {
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 200 !== $code ) {
				$data['error'] = 'GitHub a répondu ' . $code . ( in_array( $code, array( 401, 403, 404 ), true ) ? ' (jeton absent, expiré ou sans accès au dépôt).' : '.' );
			} elseif ( preg_match( '/^[\s*]*Version:\s*([0-9][0-9A-Za-z.\-]*)/mi', wp_remote_retrieve_body( $res ), $m ) ) {
				$data['version'] = $m[1];
			} else {
				$data['error'] = 'Version introuvable dans le fichier distant.';
			}
		}
		set_site_transient( 'jcp_remote', $data, $data['error'] ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS );
		return $data;
	}

	public static function package_url() {
		return sprintf( 'https://api.github.com/repos/%s/%s/zipball/%s', self::OWNER, self::REPO, rawurlencode( self::branch() ) );
	}

	public static function check( $update, $plugin_data, $plugin_file, $locales ) {
		if ( $plugin_file !== self::basename() ) {
			return $update;
		}
		$r = self::remote();
		if ( '' === $r['version'] ) {
			return $update;
		}
		return array(
			'slug'         => self::SLUG,
			'version'      => $r['version'],
			'url'          => 'https://github.com/' . self::OWNER . '/' . self::REPO,
			'package'      => self::package_url(),
			'requires_php' => '7.4',
		);
	}

	/** Téléchargement de l'archive avec le jeton (le dépôt est privé). */
	public static function download( $reply, $package, $upgrader, $hook_extra = array() ) {
		$prefix = 'https://api.github.com/repos/' . self::OWNER . '/' . self::REPO . '/zipball/';
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, $prefix ) ) {
			return $reply;
		}
		$tmp = wp_tempnam( 'jcp-update.zip' );
		$res = wp_remote_get(
			$package,
			array(
				'headers'  => self::headers(),
				'timeout'  => 300,
				'stream'   => true,
				'filename' => $tmp,
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			wp_delete_file( $tmp );
			$msg = is_wp_error( $res ) ? $res->get_error_message() : 'code ' . $code;
			return new WP_Error( 'jcp_download', 'Téléchargement depuis GitHub impossible (' . $msg . ').' );
		}
		return $tmp;
	}

	/** L'archive GitHub contient tout le dépôt : on ne garde que le dossier de l'extension. */
	public static function source( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		$ours = isset( $hook_extra['plugin'] ) && $hook_extra['plugin'] === self::basename();
		$name = basename( untrailingslashit( $source ) );
		if ( ! $ours && false === strpos( $name, self::REPO ) ) {
			return $source;
		}
		$inner = trailingslashit( $source ) . self::DIR;
		if ( ! $wp_filesystem || ! $wp_filesystem->is_dir( $inner ) ) {
			return $source;
		}
		$target = trailingslashit( $remote_source ) . self::DIR;
		if ( $wp_filesystem->is_dir( $target ) ) {
			$wp_filesystem->delete( $target, true );
		}
		if ( ! $wp_filesystem->move( $inner, $target ) ) {
			return new WP_Error( 'jcp_source', 'Impossible de préparer les fichiers de la mise à jour.' );
		}
		return trailingslashit( $target );
	}

	public static function auto( $update, $item ) {
		if ( isset( $item->plugin ) && $item->plugin === self::basename() ) {
			return (bool) jcp_opt( 'auto_update' );
		}
		return $update;
	}

	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$r = self::remote();
		return (object) array(
			'name'          => 'Jan Curry Publications',
			'slug'          => self::SLUG,
			'version'       => $r['version'] ? $r['version'] : JCP_VERSION,
			'author'        => 'David Jan',
			'homepage'      => 'https://jan-curry.ch/',
			'requires'      => '6.0',
			'requires_php'  => '7.4',
			'sections'      => array(
				'description' => 'Gestion des publications photo de jan-curry.ch. Mises à jour distribuées depuis le dépôt GitHub privé, branche ' . esc_html( self::branch() ) . '.',
			),
			'download_link' => self::package_url(),
		);
	}

	public static function flush( $upgrader, $options ) {
		if ( isset( $options['type'] ) && 'plugin' === $options['type'] ) {
			delete_site_transient( 'jcp_remote' );
		}
	}
}

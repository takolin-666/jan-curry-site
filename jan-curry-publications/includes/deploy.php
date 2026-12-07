<?php
/**
 * Déploiement immédiat : une adresse REST protégée par une clé privée déclenche
 * la mise à jour de l'extension depuis GitHub, sans attendre le cycle de 12 heures.
 *
 *   GET  /wp-json/jcp/v1/deploy   état (version installée, version GitHub, dernier déploiement)
 *   POST /wp-json/jcp/v1/deploy   lance la mise à jour en tâche de fond
 *
 * La clé est envoyée dans l'en-tête X-JCP-Key. Elle est affichée dans
 * Publications photo, onglet Mises à jour (administrateurs seulement).
 */

defined( 'ABSPATH' ) || exit;

function jcp_deploy_key() {
	$key = (string) get_option( 'jcp_deploy_key', '' );
	if ( strlen( $key ) < 32 ) {
		$key = wp_generate_password( 48, false, false );
		update_option( 'jcp_deploy_key', $key, false );
	}
	return $key;
}

function jcp_deploy_auth( WP_REST_Request $request ) {
	$sent = (string) $request->get_header( 'x_jcp_key' );
	if ( '' === $sent || ! hash_equals( jcp_deploy_key(), $sent ) ) {
		return new WP_Error( 'jcp_forbidden', 'Clé absente ou incorrecte.', array( 'status' => 403 ) );
	}
	return true;
}

add_action( 'rest_api_init', function () {
	register_rest_route(
		'jcp/v1',
		'/deploy',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'jcp_deploy_status',
				'permission_callback' => 'jcp_deploy_auth',
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'jcp_deploy_trigger',
				'permission_callback' => 'jcp_deploy_auth',
			),
		)
	);
} );

function jcp_deploy_status() {
	$remote = JCP_Updater::remote( true );
	return array(
		'installed' => JCP_VERSION,
		'github'    => $remote['version'],
		'error'     => $remote['error'],
		'last'      => get_option( 'jcp_last_deploy', null ),
		'pending'   => (bool) wp_next_scheduled( 'jcp_run_update' ),
	);
}

function jcp_deploy_trigger() {
	if ( get_transient( 'jcp_deploy_lock' ) ) {
		return new WP_REST_Response( array( 'queued' => false, 'message' => 'Un déploiement est déjà en cours.' ), 429 );
	}
	set_transient( 'jcp_deploy_lock', 1, 60 );
	JCP_Updater::remote( true );
	if ( ! wp_next_scheduled( 'jcp_run_update' ) ) {
		wp_schedule_single_event( time(), 'jcp_run_update' );
	}
	// Exécution en tâche planifiée : WordPress ne désactive pas l'extension pendant la mise à jour.
	if ( function_exists( 'spawn_cron' ) ) {
		spawn_cron();
	}
	return array(
		'queued'    => true,
		'installed' => JCP_VERSION,
		'github'    => JCP_Updater::remote()['version'],
	);
}

add_action( 'jcp_run_update', 'jcp_run_update' );
function jcp_run_update() {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/update.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	$from   = JCP_VERSION;
	$remote = JCP_Updater::remote( true );
	$result = array(
		'time' => time(),
		'from' => $from,
		'to'   => $remote['version'],
		'ok'   => false,
		'msg'  => '',
	);

	if ( '' === $remote['version'] ) {
		$result['msg'] = 'Version GitHub illisible : ' . $remote['error'];
	} elseif ( ! version_compare( $remote['version'], $from, '>' ) ) {
		$result['ok']  = true;
		$result['msg'] = 'Déjà à jour.';
	} else {
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$res      = $upgrader->upgrade( JCP_Updater::basename() );
		if ( true === $res ) {
			$result['ok']  = true;
			$result['msg'] = 'Mise à jour installée.';
		} else {
			$msgs          = $upgrader->skin->get_upgrade_messages();
			$result['msg'] = is_wp_error( $res ) ? $res->get_error_message() : implode( ' ', array_map( 'wp_strip_all_tags', (array) $msgs ) );
		}
	}
	update_option( 'jcp_last_deploy', $result, false );
	delete_transient( 'jcp_deploy_lock' );
}

/** Nouvelle clé à la demande de l'administrateur. */
add_action( 'admin_post_jcp_new_key', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Droits insuffisants.', 403 );
	}
	check_admin_referer( 'jcp_new_key' );
	delete_option( 'jcp_deploy_key' );
	jcp_deploy_key();
	wp_safe_redirect( admin_url( 'admin.php?page=jcp&tab=maj&newkey=1' ) );
	exit;
} );

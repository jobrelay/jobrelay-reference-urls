<?php
/**
 * Plugin Name:       JobRelay Reference URLs
 * Description:       Uses the job reference instead of the WordPress post ID at the end of job URLs created by the JobRelay Connector. Any timestamp after the last underscore in the reference is removed, so a job with reference ABC123_1765706400 gets the URL /jobs/job-title-abc123/ rather than /jobs/job-title-4567/. Old post ID URLs redirect to the new ones. The cleaned reference is also saved to its own meta key (_jobrelay_clean_reference).
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            JobRelay
 * Author URI:        https://jobrelay.io
 * License:           GPL-2.0-or-later
 * Text Domain:       jobrelay-reference-urls
 *
 * @package JobRelay_Reference_URLs
 */

defined( 'ABSPATH' ) || exit;

/**
 * The number of existing jobs updated in each background batch.
 */
const JOBRELAY_REFURL_BATCH_SIZE = 50;

/**
 * Checks the JobRelay Connector functions this plugin needs are available.
 *
 * @return bool True when the connector is active.
 */
function jobrelay_refurl_connector_active() {
	return function_exists( 'jobrelay_wpcon_get_job_post_type_name' ) && function_exists( 'jobrelay_wpcon_get_job_reference_meta_key' );
}

/**
 * Removes the timestamp from the end of a job reference.
 *
 * ABC123_1765706400 becomes ABC123. Only a run of digits after the last underscore is removed,
 * so a reference such as JOB_ABC without a timestamp is left as it is.
 *
 * @param  string $reference The job reference as sent.
 * @return string            The reference without the timestamp.
 */
function jobrelay_refurl_clean_reference( $reference ) {

	$reference = trim( (string) $reference );
	$cleaned   = preg_replace( '/_\d+$/', '', $reference );

	/**
	 * Filters the cleaned job reference used in the job URL.
	 *
	 * @param string $cleaned   The reference without the timestamp.
	 * @param string $reference The reference as sent.
	 */
	return (string) apply_filters( 'jobrelay_refurl_clean_reference', $cleaned, $reference );

}

/**
 * Gets the stored job reference for a job.
 *
 * @param  int $post_id The job post ID.
 * @return string       The stored reference, or an empty string.
 */
function jobrelay_refurl_get_stored_reference( $post_id ) {

	$reference = get_post_meta( $post_id, jobrelay_wpcon_get_job_reference_meta_key(), true );

	return is_scalar( $reference ) ? (string) $reference : '';

}

/**
 * Gets the meta key the cleaned job reference (without the timestamp) is saved to.
 *
 * @return string The meta key.
 */
function jobrelay_refurl_get_clean_reference_meta_key() {

	/**
	 * Filters the meta key the cleaned job reference is saved to. Return an empty string to stop saving it.
	 *
	 * @param string $meta_key The meta key. Default _jobrelay_clean_reference.
	 */
	return (string) apply_filters( 'jobrelay_refurl_clean_reference_meta_key', '_jobrelay_clean_reference' );

}

/**
 * Saves the cleaned job reference (without the timestamp) to its own meta key.
 *
 * The full reference the connector stores is not changed.
 *
 * @param int $post_id The job post ID.
 */
function jobrelay_refurl_save_clean_reference( $post_id ) {

	$meta_key = jobrelay_refurl_get_clean_reference_meta_key();

	if ( '' === $meta_key ) {
		return;
	}

	$reference = jobrelay_refurl_get_stored_reference( $post_id );

	if ( '' === $reference ) {
		return;
	}

	update_post_meta( $post_id, $meta_key, jobrelay_refurl_clean_reference( $reference ) );

}

/**
 * Finds a job by its cleaned reference (without the timestamp).
 *
 * If more than one job has the same cleaned reference (e.g. a job reposted with a new
 * timestamp), the most recent published one is returned.
 *
 * @param  string $clean_reference The cleaned reference, e.g. ABC123.
 * @return int                     The job post ID, or 0 if none was found.
 */
function jobrelay_refurl_get_job_by_clean_reference( $clean_reference ) {

	$clean_reference = sanitize_text_field( $clean_reference );
	$meta_key        = jobrelay_refurl_get_clean_reference_meta_key();

	if ( '' === $clean_reference || '' === $meta_key || ! jobrelay_refurl_connector_active() ) {
		return 0;
	}

	$ids = get_posts(
		[
			'post_type'      => jobrelay_wpcon_get_job_post_type_name(),
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_key'       => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $clean_reference, // phpcs:ignore WordPress.DB.SlowDBQuery
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]
	);

	return ! empty( $ids ) ? (int) $ids[0] : 0;

}

/**
 * Swaps the post ID at the end of a job slug for the cleaned job reference.
 *
 * Only slugs that end in -{post ID}, which is how the connector builds them, are changed.
 * Any other slug (for example one edited by hand) is returned unchanged.
 *
 * @param  string $slug      The current slug, e.g. sales-manager-4567.
 * @param  int    $post_id   The job post ID.
 * @param  string $reference The job reference, e.g. ABC123_1765706400.
 * @return string            The new slug, e.g. sales-manager-abc123.
 */
function jobrelay_refurl_build_slug( $slug, $post_id, $reference ) {

	$suffix = '-' . absint( $post_id );

	// only change slugs that end with the post ID.
	if ( '' === $slug || substr( $slug, -strlen( $suffix ) ) !== $suffix ) {
		return $slug;
	}

	$reference = sanitize_title( jobrelay_refurl_clean_reference( $reference ) );

	// no usable reference - keep the post ID.
	if ( '' === $reference ) {
		return $slug;
	}

	$new_slug = substr( $slug, 0, -strlen( $suffix ) ) . '-' . $reference;

	/**
	 * Filters the job slug built from the job reference.
	 *
	 * @param string $new_slug  The new slug.
	 * @param string $slug      The slug the connector built (ending in the post ID).
	 * @param int    $post_id   The job post ID.
	 * @param string $reference The cleaned, sanitised reference.
	 */
	return (string) apply_filters( 'jobrelay_refurl_slug', $new_slug, $slug, $post_id, $reference );

}

/**
 * Changes the slug the connector sets when a job that already exists is updated.
 *
 * The reference is already stored for jobs being updated, so the slug goes straight to the
 * reference version and does not switch back to the post ID on every update.
 *
 * @param  array $args        The post args the connector passes to wp_update_post.
 * @param  int   $job_post_id The job post ID.
 * @return array              The amended args.
 */
function jobrelay_refurl_filter_update_job_post_args( $args, $job_post_id ) {

	if ( ! jobrelay_refurl_connector_active() || empty( $args['post_name'] ) ) {
		return $args;
	}

	$reference = jobrelay_refurl_get_stored_reference( $job_post_id );

	// a new job - the reference is not saved yet, so this is handled once the job is complete.
	if ( '' === $reference ) {
		return $args;
	}

	$args['post_name'] = jobrelay_refurl_build_slug( $args['post_name'], $job_post_id, $reference );

	return $args;

}

add_filter( 'jobrelay_wpcon_update_job_post_args', 'jobrelay_refurl_filter_update_job_post_args', 10, 2 );

/**
 * Updates a job's slug to use its reference, if it still ends in the post ID.
 *
 * WordPress stores the old slug, so the old URL redirects to the new one.
 *
 * @param  int $post_id The job post ID.
 * @return bool         True if the slug was changed.
 */
function jobrelay_refurl_update_job_slug( $post_id ) {

	$post = get_post( $post_id );

	if ( ! $post || jobrelay_wpcon_get_job_post_type_name() !== $post->post_type ) {
		return false;
	}

	$new_slug = jobrelay_refurl_build_slug( $post->post_name, $post->ID, jobrelay_refurl_get_stored_reference( $post->ID ) );

	if ( $new_slug === $post->post_name ) {
		return false;
	}

	$updated = wp_update_post(
		[
			'ID'        => $post->ID,
			'post_name' => $new_slug,
		],
		true
	);

	return ! is_wp_error( $updated ) && 0 !== $updated;

}

/**
 * Sets the slug for a new job once the connector has saved its reference.
 *
 * Runs early on jobrelay_wpcon_job_inserted_complete so the social image, Google Indexing
 * and other add-ons that run later see the final URL.
 *
 * @param int $job_post_id The job post ID.
 */
function jobrelay_refurl_job_inserted_complete( $job_post_id ) {

	if ( ! jobrelay_refurl_connector_active() ) {
		return;
	}

	jobrelay_refurl_save_clean_reference( $job_post_id );
	jobrelay_refurl_update_job_slug( $job_post_id );

}

add_action( 'jobrelay_wpcon_job_inserted_complete', 'jobrelay_refurl_job_inserted_complete', 5, 1 );

/**
 * Updates a batch of existing jobs: saves the cleaned reference and changes URLs that still end in the post ID.
 *
 * @param  int $after_id Only jobs with an ID above this are checked.
 * @param  int $limit    How many jobs to check.
 * @return array         The number of jobs checked and changed, and the last ID checked.
 */
function jobrelay_refurl_update_existing_jobs( $after_id = 0, $limit = JOBRELAY_REFURL_BATCH_SIZE ) {

	global $wpdb;

	$result = [
		'checked' => 0,
		'changed' => 0,
		'last_id' => absint( $after_id ),
	];

	if ( ! jobrelay_refurl_connector_active() ) {
		return $result;
	}

	// jobs that have a reference stored, in ID order.
	$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value <> ''
			WHERE p.post_type = %s AND p.ID > %d AND p.post_status NOT IN ( 'auto-draft', 'inherit' )
			ORDER BY p.ID ASC LIMIT %d",
			jobrelay_wpcon_get_job_reference_meta_key(),
			jobrelay_wpcon_get_job_post_type_name(),
			absint( $after_id ),
			absint( $limit )
		)
	);

	foreach ( $ids as $id ) {

		++$result['checked'];
		$result['last_id'] = absint( $id );

		jobrelay_refurl_save_clean_reference( $id );

		if ( jobrelay_refurl_update_job_slug( $id ) ) {
			++$result['changed'];
		}

	}

	return $result;

}

/**
 * Runs one background batch of existing jobs and schedules the next one until all are done.
 *
 * @param int $after_id Only jobs with an ID above this are checked.
 */
function jobrelay_refurl_cron_update_existing_jobs( $after_id = 0 ) {

	$result = jobrelay_refurl_update_existing_jobs( $after_id );

	// a full batch - there may be more.
	if ( $result['checked'] >= JOBRELAY_REFURL_BATCH_SIZE ) {
		wp_schedule_single_event( time() + 30, 'jobrelay_refurl_update_existing_jobs', [ $result['last_id'] ] );
	}

}

add_action( 'jobrelay_refurl_update_existing_jobs', 'jobrelay_refurl_cron_update_existing_jobs', 10, 1 );

/**
 * On activation, starts updating the URLs of jobs already on the site in the background.
 */
function jobrelay_refurl_activate() {

	if ( ! wp_next_scheduled( 'jobrelay_refurl_update_existing_jobs', [ 0 ] ) ) {
		wp_schedule_single_event( time(), 'jobrelay_refurl_update_existing_jobs', [ 0 ] );
	}

}

register_activation_hook( __FILE__, 'jobrelay_refurl_activate' );

/**
 * Shows a notice if the JobRelay Connector is not active.
 */
function jobrelay_refurl_missing_connector_notice() {

	if ( jobrelay_refurl_connector_active() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>' . esc_html__( 'JobRelay Reference URLs needs the JobRelay Connector plugin to be active.', 'jobrelay-reference-urls' ) . '</p></div>';

}

add_action( 'admin_notices', 'jobrelay_refurl_missing_connector_notice' );

/**
 * WP-CLI: wp jobrelay-reference-urls update
 *
 * Updates the URLs and cleaned references of all existing jobs straight away, instead of waiting for the background batches.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {

	WP_CLI::add_command(
		'jobrelay-reference-urls update',
		function () {

			if ( ! jobrelay_refurl_connector_active() ) {
				WP_CLI::error( 'The JobRelay Connector plugin is not active.' );
			}

			$after_id = 0;
			$checked  = 0;
			$changed  = 0;

			do {
				$result    = jobrelay_refurl_update_existing_jobs( $after_id, 200 );
				$after_id  = $result['last_id'];
				$checked  += $result['checked'];
				$changed  += $result['changed'];
			} while ( $result['checked'] >= 200 );

			WP_CLI::success( sprintf( '%d jobs checked, %d URLs changed.', $checked, $changed ) );

		}
	);

}

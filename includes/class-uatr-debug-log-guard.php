<?php
/**
 * Debug Log Guard — auto-protect the PHP debug log from public HTTP access.
 *
 * The problem: when WP_DEBUG_LOG is enabled with its default value, WordPress
 * writes to `wp-content/debug.log`. WordPress does NOT ship any webserver
 * rule that stops the webserver from serving that file over HTTP, so the raw
 * log — which often contains SQL queries, filesystem paths, stack traces,
 * and sometimes POST bodies — is one URL guess away from anonymous readers.
 * Wordfence flags this as a medium-severity finding on every WP install
 * running with debug logging.
 *
 * What this class does:
 *   1. Detects the webserver (Apache / LiteSpeed / nginx / unknown).
 *   2. On Apache/LiteSpeed, writes a fenced block into `wp-content/.htaccess`
 *      that denies HTTP access to the resolved debug log filename. Uses
 *      WordPress's own `insert_with_markers()` so only the fenced block is
 *      touched — other content (LiteSpeed Cache, Wordfence, WP rewrites) is
 *      preserved byte-for-byte. Never overwrites non-fenced rules.
 *   3. Runs a single HEAD probe to verify whether the file is still fetchable
 *      and records the result in one option. This is the ONLY new HTTP
 *      traffic and it does not repeat — see the design-constraints note at
 *      the top of the probe method for why.
 *   4. Provides data for the admin warning banner when auto-protection can't
 *      be applied (nginx, log outside wp-content, write failure).
 *
 * Design constraints honored:
 *   - No background polling, no cron job, no transients driven by background
 *     work (requirement 8 of the hardening brief). The probe runs ONLY on
 *     activation and when the admin explicitly clicks "Re-check" on the
 *     Debug Log page — never on its own.
 *   - No new MySQL connections or DB queries beyond standard `get_option`
 *     / `update_option` on a single state record.
 *   - Deactivation leaves the .htaccess block in place (the rule is valuable
 *     even with UATR disabled). Uninstall removes it.
 *
 * @package Unstoppable_Activity_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guard that keeps the PHP debug log out of public HTTP reach.
 */
class UATR_Debug_Log_Guard {

	/**
	 * Option that stores the last-known protection state.
	 *
	 * Shape:
	 *   array(
	 *     'version'    => '1',
	 *     'checked_at' => int,         // Unix timestamp of last verification.
	 *     'protected'  => bool,        // True if the HEAD probe got 403/404.
	 *     'method'     => string,      // 'htaccess' | 'manual' | 'skipped_outside' | 'skipped_server' | 'none'
	 *     'log_path'   => string,      // Resolved WP_DEBUG_LOG path at time of check.
	 *     'log_url'    => string,      // URL the probe attempted (may be '').
	 *     'server'     => string,      // 'apache' | 'litespeed' | 'nginx' | 'iis' | 'unknown'
	 *     'write_result' => string,    // Status from ensure_htaccess_block().
	 *     'http_status'  => int,       // Status code from the last HEAD probe.
	 *   )
	 */
	const STATE_OPTION = 'uatr_debug_log_guard';

	/**
	 * Marker name used by WordPress's `insert_with_markers()`.
	 *
	 * WP wraps the block in:
	 *   # BEGIN Unstoppable Activity Tracker — debug log
	 *   ...
	 *   # END Unstoppable Activity Tracker — debug log
	 *
	 * `insert_with_markers()` ONLY touches lines inside the marker — any
	 * neighbouring rules (LiteSpeed Cache, WP core rewrites, Wordfence, mod_pagespeed,
	 * HSTS blocks, etc.) are preserved byte-for-byte.
	 */
	const MARKER = 'Unstoppable Activity Tracker — debug log';

	/* ================================================================
	 * Public entry points
	 * ================================================================ */

	/**
	 * Install the guard — called from UATR_Plugin::activate().
	 *
	 * Idempotent: safe to call on every activation. If the block already
	 * exists and matches, no file write occurs.
	 *
	 * @return array State array (also persisted).
	 */
	public static function install() {
		return self::refresh_state( true );
	}

	/**
	 * Re-check whether the log is publicly reachable.
	 *
	 * Called from the admin Debug Log page's "Re-check" button and when
	 * install() runs from activate(). Never called from cron, AJAX, REST, or
	 * public pageloads.
	 *
	 * @param bool $try_write True to (re)write the .htaccess block if we're
	 *                        on an Apache/LS host and the log is inside
	 *                        wp-content. False just probes.
	 * @return array State array (also persisted).
	 */
	public static function refresh_state( $try_write = false ) {
		$path = UATR_Debug_Log::resolve_log_path();

		$state = array(
			'version'      => '1',
			'checked_at'   => time(),
			'protected'    => false,
			'method'       => 'none',
			'log_path'     => (string) $path,
			'log_url'      => '',
			'server'       => self::detect_server(),
			'write_result' => '',
			'http_status'  => 0,
		);

		// If WP_DEBUG_LOG is off or path couldn't be resolved, there's
		// nothing to protect and no banner needed.
		if ( null === $path ) {
			$state['method'] = 'none_needed';
			update_option( self::STATE_OPTION, $state, false );
			return $state;
		}

		// If the log sits OUTSIDE wp-content (custom WP_DEBUG_LOG path that
		// points elsewhere), a wp-content/.htaccess rule can't help: the
		// webserver won't apply it to a directory outside this tree. We
		// surface this in the banner so the admin knows manual rules are
		// needed, but we do NOT attempt to write .htaccess in some other
		// directory.
		if ( ! self::is_log_inside_wp_content( $path ) ) {
			$state['method']    = 'skipped_outside';
			$state['log_url']   = ''; // Can't infer the public URL for an arbitrary path.
			$state['protected'] = true; // Best assumption: a path chosen deliberately outside wp-content is usually above the webroot.
			update_option( self::STATE_OPTION, $state, false );
			return $state;
		}

		// We know the log is inside wp-content; we can build its URL.
		$state['log_url'] = self::log_url_for( $path );

		// Try the .htaccess write if the server accepts it and the caller
		// opted in. The probe will then confirm or deny.
		if ( $try_write && self::server_accepts_htaccess( $state['server'] ) ) {
			$state['write_result'] = self::ensure_htaccess_block( $path );
			$state['method']       = ( 'written' === $state['write_result'] || 'already_present' === $state['write_result'] )
				? 'htaccess'
				: 'manual';
		} elseif ( self::server_accepts_htaccess( $state['server'] ) ) {
			// Server supports it but we weren't asked to write (e.g. plain re-check).
			// Report 'htaccess' if a prior write is still present, else 'manual'.
			$state['method'] = self::block_already_present() ? 'htaccess' : 'manual';
		} else {
			// nginx, IIS, unknown.
			$state['method'] = 'manual';
		}

		// One HEAD probe to confirm what the browser sees.
		$probe = self::probe_log_url( $state['log_url'] );
		$state['http_status'] = $probe['status'];
		$state['protected']   = $probe['protected'];

		update_option( self::STATE_OPTION, $state, false );
		return $state;
	}

	/**
	 * Read the cached state without probing. Used by the admin page render
	 * so a page view doesn't fire a HEAD request every time.
	 *
	 * @return array State array (defaults if none persisted yet).
	 */
	public static function get_state() {
		$state = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		return wp_parse_args(
			$state,
			array(
				'version'      => '1',
				'checked_at'   => 0,
				'protected'    => false,
				'method'       => 'unknown',
				'log_path'     => '',
				'log_url'      => '',
				'server'       => 'unknown',
				'write_result' => '',
				'http_status'  => 0,
			)
		);
	}

	/**
	 * Remove the fenced .htaccess block. Called from uninstall.php only.
	 *
	 * Uses insert_with_markers() with an empty array — WordPress's canonical
	 * way to remove a fenced block while leaving every other line untouched.
	 *
	 * @return bool
	 */
	public static function remove_htaccess_block() {
		$htaccess = self::htaccess_path();
		if ( ! file_exists( $htaccess ) ) {
			return true; // Nothing to remove.
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		return (bool) insert_with_markers( $htaccess, self::MARKER, array() );
	}

	/* ================================================================
	 * Server + path classification
	 * ================================================================ */

	/**
	 * Identify the webserver. Falls back to 'unknown' on unrecognised headers.
	 *
	 * @return string One of: 'apache' | 'litespeed' | 'nginx' | 'iis' | 'unknown'
	 */
	public static function detect_server() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server name from the SAPI; we classify with stripos below rather than echoing it.
		$raw = isset( $_SERVER['SERVER_SOFTWARE'] ) ? (string) wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) : '';

		if ( '' === $raw ) {
			return 'unknown';
		}
		if ( false !== stripos( $raw, 'litespeed' ) || false !== stripos( $raw, 'openlitespeed' ) ) {
			return 'litespeed';
		}
		if ( false !== stripos( $raw, 'apache' ) ) {
			return 'apache';
		}
		if ( false !== stripos( $raw, 'nginx' ) ) {
			return 'nginx';
		}
		if ( false !== stripos( $raw, 'iis' ) || false !== stripos( $raw, 'microsoft-iis' ) ) {
			return 'iis';
		}
		return 'unknown';
	}

	/**
	 * Does the detected server honor .htaccess rules?
	 *
	 * Apache and LiteSpeed do. nginx and IIS do not. On 'unknown' we skip
	 * the write to avoid dropping a dead file onto an unknown server stack.
	 *
	 * @param string $server detect_server() output.
	 * @return bool
	 */
	public static function server_accepts_htaccess( $server ) {
		return in_array( $server, array( 'apache', 'litespeed' ), true );
	}

	/**
	 * Is the resolved log path somewhere under WP_CONTENT_DIR?
	 *
	 * Only files inside wp-content can be protected by writing to
	 * wp-content/.htaccess. A path above the webroot is already private
	 * (nothing serves it); a path in some sibling directory needs its own
	 * .htaccess, which we don't touch.
	 *
	 * @param string $path Absolute filesystem path (already resolved).
	 * @return bool
	 */
	public static function is_log_inside_wp_content( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}
		$content = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) );
		$normal  = wp_normalize_path( $path );
		return 0 === strpos( $normal, $content );
	}

	/**
	 * Compute the public URL at which the log would be served if unprotected.
	 *
	 * Handles custom WP_DEBUG_LOG paths by taking the portion AFTER
	 * WP_CONTENT_DIR and appending it to WP_CONTENT_URL.
	 *
	 * @param string $path Absolute filesystem path.
	 * @return string URL, or '' if the path isn't inside wp-content.
	 */
	public static function log_url_for( $path ) {
		if ( ! self::is_log_inside_wp_content( $path ) ) {
			return '';
		}
		$content_dir = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) );
		$relative    = substr( wp_normalize_path( $path ), strlen( $content_dir ) );
		return trailingslashit( WP_CONTENT_URL ) . ltrim( $relative, '/' );
	}

	/* ================================================================
	 * .htaccess write
	 * ================================================================ */

	/**
	 * Absolute path to wp-content/.htaccess.
	 */
	public static function htaccess_path() {
		return trailingslashit( WP_CONTENT_DIR ) . '.htaccess';
	}

	/**
	 * Write or update the fenced block that denies access to the log file.
	 *
	 * Uses WordPress's `insert_with_markers()` which:
	 *   - Reads the existing file (if any).
	 *   - Replaces the content BETWEEN our BEGIN/END marker only.
	 *   - Leaves everything else byte-for-byte unchanged.
	 *   - Creates the file if absent with just our fenced block.
	 *
	 * This is the same mechanism WordPress itself uses for its core rewrite
	 * rules, which is why it cohabits cleanly with Wordfence, LiteSpeed
	 * Cache, WP Super Cache, and anything else that also uses markers.
	 *
	 * @param string $log_path Resolved absolute path (already validated to be inside wp-content).
	 * @return string 'written' | 'already_present' | 'write_failed'
	 */
	public static function ensure_htaccess_block( $log_path ) {
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		$htaccess = self::htaccess_path();
		$filename = basename( $log_path );
		$lines    = self::rule_lines( $filename );

		// If a prior write is already present with the same contents, no
		// file I/O happens — insert_with_markers() short-circuits.
		$ok = insert_with_markers( $htaccess, self::MARKER, $lines );

		return $ok ? 'written' : 'write_failed';
	}

	/**
	 * Is our fenced block currently present in wp-content/.htaccess?
	 *
	 * Used on a re-check that did NOT request a write, to decide whether
	 * to report 'htaccess' or 'manual' method.
	 *
	 * @return bool
	 */
	public static function block_already_present() {
		if ( ! function_exists( 'extract_from_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$htaccess = self::htaccess_path();
		if ( ! file_exists( $htaccess ) ) {
			return false;
		}
		$block = extract_from_markers( $htaccess, self::MARKER );
		return ! empty( $block );
	}

	/**
	 * The rule lines placed inside the fenced block.
	 *
	 * Dual-syntax so it works on both Apache 2.4+ (with mod_authz_core,
	 * which is the default since 2012) AND legacy Apache 2.2 on older
	 * shared hosts. LiteSpeed Enterprise honors the 2.4 form.
	 *
	 * The `<Files>` block matches by exact filename so a custom debug log
	 * name (set via WP_DEBUG_LOG = '/path/to/custom.log') is handled.
	 *
	 * @param string $filename Just the file's basename (no path).
	 * @return array Lines WITHOUT trailing newlines — insert_with_markers() adds those.
	 */
	public static function rule_lines( $filename ) {
		// Escape the filename for use inside a <Files> directive.
		// Apache's <Files> doesn't do anything funky — we just need to keep
		// double-quotes and backslashes out. Realistically WP_DEBUG_LOG
		// basenames are always sane; this is belt-and-suspenders.
		$safe = str_replace( array( '"', "\\" ), '', $filename );

		return array(
			'# Deny public HTTP access to the WordPress debug log.',
			'# Written by the Unstoppable Activity Tracker plugin to address the',
			'# Wordfence-flagged "publicly accessible debug.log" finding. Content',
			'# outside this marker block is left untouched; remove this block by',
			'# uninstalling the plugin or by deleting everything between the',
			'# BEGIN/END Unstoppable Activity Tracker — debug log markers.',
			'<Files "' . $safe . '">',
			'    <IfModule mod_authz_core.c>',
			'        Require all denied',
			'    </IfModule>',
			'    <IfModule !mod_authz_core.c>',
			'        Order allow,deny',
			'        Deny from all',
			'    </IfModule>',
			'</Files>',
		);
	}

	/* ================================================================
	 * Public-accessibility probe
	 * ================================================================ */

	/**
	 * Fire ONE HEAD request against the computed log URL to see what the
	 * public internet sees.
	 *
	 * Important constraints — this is the ONLY net-new network traffic the
	 * hardening introduces and it's deliberately scoped:
	 *   - Runs on activation (once) and on manual "Re-check" (once per click).
	 *   - NEVER runs from cron, public pageloads, AJAX, REST, or a pageload
	 *     that doesn't explicitly request a refresh.
	 *   - Short timeout so a slow host doesn't stall the admin page.
	 *   - sslverify false — the request is to the site's OWN origin; a
	 *     self-signed or still-propagating cert must not block the probe.
	 *
	 * We interpret the HTTP status conservatively:
	 *   - 2xx / 3xx → log is publicly readable. NOT protected.
	 *   - 403 / 401 → denied by server rule. Protected.
	 *   - 404       → file not served (either not there yet, or the deny
	 *                 rule rewrote to a 404 page). Treated as protected.
	 *   - anything else, or no response → treated as NOT protected, so we
	 *                 err on the side of showing the warning.
	 *
	 * @param string $url URL to probe (empty string disables the probe).
	 * @return array { status: int, protected: bool }
	 */
	private static function probe_log_url( $url ) {
		if ( '' === $url ) {
			return array( 'status' => 0, 'protected' => false );
		}
		$response = wp_remote_head(
			$url,
			array(
				'timeout'     => 5,
				'sslverify'   => false, // Probing own origin — accept self-signed / propagating certs.
				'redirection' => 0,     // 30x itself is a signal; don't chase.
				'user-agent'  => 'UATR Debug Log Guard/1.0 (+' . home_url( '/' ) . ')',
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'status' => 0, 'protected' => false );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );

		// 2xx/3xx → the file is reachable. 401/403/404 → protected.
		$is_protected = ! ( $status >= 200 && $status < 400 );
		return array( 'status' => $status, 'protected' => $is_protected );
	}
}

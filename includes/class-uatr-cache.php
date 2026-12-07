<?php
/**
 * Transient-backed query cache for aggregate reads.
 *
 * Centralises caching for the hot read paths identified in the 2.3.6
 * performance audit:
 *
 *   - REST /stats (the big one — unbounded COUNT(*) on the events table)
 *   - REST /ping (shares the full-table COUNT)
 *   - Admin "Activity Log" pager COUNT
 *   - Insights AJAX aggregates (4 queries × 4 range buttons)
 *
 * Design:
 *
 *   - Each cache entry has a SHORT TTL (default 5 min for stats, 60 s for
 *     admin pagination) that caps worst-case staleness if an invalidation
 *     is somehow missed. The TTL is the fail-safe, NOT the primary
 *     freshness mechanism.
 *
 *   - Primary freshness comes from `bust()`, called by UATR_Logger::log()
 *     after every successful INSERT. This makes the cache immediately
 *     invalid the instant a new event lands, so dashboards never show
 *     stale totals in normal operation.
 *
 *   - `get_or_compute()` guarantees the compute callback runs at most
 *     once per cache key per worker (no stampede on cache miss within a
 *     single request).
 *
 *   - Across concurrent workers, a cache miss can race — N workers
 *     may each compute and overwrite the same key. That's bounded by
 *     the request's own concurrency cap (typically a handful on shared
 *     hosting), the overwrites are consistent (same data), and avoiding
 *     it would require a lock that itself holds DB connections. Not
 *     worth the complexity at UATR's scale.
 *
 * @package Unstoppable_Activity_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache helper.
 */
class UATR_Cache {

	/**
	 * Common transient key prefix. All UATR cache keys start with this so
	 * bust() can clear them with one option scan.
	 */
	const PREFIX = 'uatr_c_';

	/**
	 * Default TTLs (seconds) for each cache family. Per-call overrides
	 * allowed via get_or_compute's $ttl argument.
	 */
	const TTL_STATS        = 300;  // 5 min — REST /stats + /ping.
	const TTL_INSIGHTS     = 60;   // 1 min — admin AJAX, user clicking range buttons.
	const TTL_ADMIN_LOG    = 60;   // 1 min — admin pager COUNT(*).
	const TTL_EVENT_COUNT  = 300;  // 5 min — Installer::count_events() callers.

	/**
	 * Option that records (if it was ever bumped) when we last invalidated.
	 * Not functionally used right now — reserved for diagnostics and for
	 * a future "last cache bust" admin indicator.
	 */
	const LAST_BUST_OPTION = 'uatr_cache_last_bust';

	/**
	 * Get a cached value, or compute + store if missing.
	 *
	 * @param string   $key      Cache key (will be prefixed; use a short identifier).
	 * @param int      $ttl      Max seconds to serve from cache without a fresh compute.
	 * @param callable $compute  Thunk that produces the value on cache miss. Must return
	 *                           a value other than false (false is the "cache miss" sentinel
	 *                           from get_transient and would cause us to recompute every call).
	 * @return mixed The cached or freshly-computed value.
	 */
	public static function get_or_compute( $key, $ttl, callable $compute ) {
		$full_key = self::PREFIX . $key;
		$cached   = get_transient( $full_key );
		if ( false !== $cached ) {
			return $cached;
		}
		$fresh = call_user_func( $compute );
		// Protect against callables that return false — we use false as the
		// "missing" marker, so a legit false result would never cache. Wrap
		// it so it caches correctly. In practice our compute callbacks
		// return arrays or ints, but this keeps the utility robust.
		$to_cache = ( false === $fresh ) ? 0 : $fresh;
		set_transient( $full_key, $to_cache, (int) $ttl );
		return $fresh;
	}

	/**
	 * Delete every UATR cache entry.
	 *
	 * Called by UATR_Logger::log() after each successful INSERT so dashboards
	 * reflect new events within one request instead of waiting out the TTL.
	 * Also safe to call manually (e.g. from a future admin "Refresh stats" button).
	 *
	 * Implementation: enumerates the known key list below instead of scanning
	 * wp_options with a LIKE query — the LIKE scan would be more expensive
	 * than it saves. The list is the authoritative inventory of every cache
	 * UATR creates; any new cache site MUST add its key here.
	 */
	public static function bust() {
		$keys = array(
			// REST /stats + /ping (full-table aggregates).
			'stats_total',
			'stats_last_24h',
			'stats_last_7d',
			'stats_by_object',
			'event_count',
			// Admin Activity Log pager (unfiltered COUNT only).
			'admin_log_count_total',
			// Insights AJAX, one per range button.
			'insights_24h',
			'insights_7d',
			'insights_30d',
			'insights_90d',
		);
		foreach ( $keys as $key ) {
			delete_transient( self::PREFIX . $key );
		}
		// Record for diagnostics (very cheap option update — autoload=no).
		update_option( self::LAST_BUST_OPTION, time(), false );
	}
}

<?php
/**
 * Audit History Repository (Custom Table + In-Memory Fallback for Tests).
 *
 * Stores snapshots in {$wpdb->prefix}timelygp_agent_friendly_audits and automatically prunes
 * rows beyond the latest 20 runs per url_hash.
 *
 * @package TimelygpAgentFriendly\Audit
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Audit;

use TimelygpAgentFriendly\Database\Installer;

final class AuditRepository {
	public const MAX_RUNS_PER_URL = 20;

	/** @var array<int, array<string, mixed>> In-memory store when $wpdb is absent in unit tests. */
	private array $memory_rows = array();

	/**
	 * Compute normalized SHA-256 hash for a target URL.
	 */
	public static function hash_url( string $url ): string {
		$normalized = rtrim( trim( $url ), '/' );
		return hash( 'sha256', strtolower( $normalized ) );
	}

	/**
	 * Save an audit snapshot and prune older runs beyond MAX_RUNS_PER_URL.
	 *
	 * @param array<string, mixed> $snapshot Audit payload.
	 * @return int Inserted row ID (or in-memory sequence ID).
	 */
	public function save( array $snapshot ): int {
		$target_url    = (string) ( $snapshot['target_url'] ?? '' );
		$url_hash      = self::hash_url( $target_url );
		$post_id       = isset( $snapshot['post_id'] ) && (int) $snapshot['post_id'] > 0 ? (int) $snapshot['post_id'] : null;
		$run_id        = isset( $snapshot['run_id'] ) ? (int) $snapshot['run_id'] : time();
		$scope         = (string) ( $snapshot['scope'] ?? 'homepage' );
		$score_data    = is_array( $snapshot['score'] ?? null ) ? $snapshot['score'] : array();
		$overall_score = isset( $score_data['overall_score'] ) && null !== $score_data['overall_score']
			? (int) $score_data['overall_score']
			: null;
		$grade         = isset( $score_data['grade'] ) && is_string( $score_data['grade'] ) ? $score_data['grade'] : null;
		$pillar_json   = $this->encode_json( $score_data );
		$checks_json   = $this->encode_json( $snapshot['checks'] ?? array() );
		$external_json = isset( $snapshot['external'] ) ? $this->encode_json( $snapshot['external'] ) : null;
		$created_at    = function_exists( 'current_time' ) ? (string) current_time( 'mysql', true ) : gmdate( 'Y-m-d H:i:s' );

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'insert' ) ) {
			Installer::ensure_tables();
			$table = $wpdb->prefix . 'timelygp_agent_friendly_audits';
			$data  = array(
				'post_id'       => $post_id,
				'url_hash'      => $url_hash,
				'target_url'    => $target_url,
				'run_id'        => $run_id,
				'scope'         => $scope,
				'overall_score' => $overall_score,
				'grade'         => $grade,
				'pillar_scores' => $pillar_json,
				'checks_json'   => $checks_json,
				'external_json' => $external_json,
				'created_at'    => $created_at,
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert( $table, $data );
			$insert_id = isset( $wpdb->insert_id ) ? (int) $wpdb->insert_id : 0;

			$this->prune_old_runs_db( $url_hash );
			return $insert_id;
		}

		// In-memory fallback for standalone CLI unit tests.
		$id                  = count( $this->memory_rows ) + 1;
		$this->memory_rows[] = array(
			'id'            => $id,
			'post_id'       => $post_id,
			'url_hash'      => $url_hash,
			'target_url'    => $target_url,
			'run_id'        => $run_id,
			'scope'         => $scope,
			'overall_score' => $overall_score,
			'grade'         => $grade,
			'pillar_scores' => $pillar_json,
			'checks_json'   => $checks_json,
			'external_json' => $external_json,
			'created_at'    => $created_at,
		);

		$this->prune_old_runs_memory( $url_hash );
		return $id;
	}

	/**
	 * Retrieve latest snapshot (optionally filtered by target URL).
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_latest( ?string $target_url = null ): ?array {
		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_row' ) ) {
			Installer::ensure_tables();
			$table = $wpdb->prefix . 'timelygp_agent_friendly_audits';
			if ( null !== $target_url && '' !== trim( $target_url ) ) {
				$hash = self::hash_url( $target_url );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE url_hash = %s ORDER BY id DESC LIMIT 1', $table, $hash ), ARRAY_A );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', $table ), ARRAY_A );
			}
			return is_array( $row ) ? $this->hydrate_row( $row ) : null;
		}

		$candidates = array_reverse( $this->memory_rows );
		foreach ( $candidates as $row ) {
			if ( null === $target_url || '' === trim( $target_url ) || $row['url_hash'] === self::hash_url( $target_url ) ) {
				return $this->hydrate_row( $row );
			}
		}

		return null;
	}

	/**
	 * Retrieve recent audit history list.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent( int $limit = 15 ): array {
		$limit = max( 1, min( 50, $limit ) );

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_results' ) ) {
			Installer::ensure_tables();
			$table = $wpdb->prefix . 'timelygp_agent_friendly_audits';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id, target_url, run_id, scope, overall_score, grade, created_at FROM %i ORDER BY id DESC LIMIT %d', $table, $limit ), ARRAY_A );
			return is_array( $rows ) ? $rows : array();
		}

		return array_slice( array_reverse( $this->memory_rows ), 0, $limit );
	}

	private function prune_old_runs_db( string $url_hash ): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return;
		}

		$table = $wpdb->prefix . 'timelygp_agent_friendly_audits';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$keep_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE url_hash = %s ORDER BY id DESC LIMIT %d', $table, $url_hash, self::MAX_RUNS_PER_URL ) );

		if ( ! is_array( $keep_ids ) || count( $keep_ids ) < self::MAX_RUNS_PER_URL ) {
			return;
		}

		$cutoff_id = min( array_map( 'intval', $keep_ids ) );
		if ( $cutoff_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE url_hash = %s AND id < %d', $table, $url_hash, $cutoff_id ) );
		}
	}

	private function prune_old_runs_memory( string $url_hash ): void {
		$matching_indices = array();
		foreach ( $this->memory_rows as $idx => $row ) {
			if ( $row['url_hash'] === $url_hash ) {
				$matching_indices[] = $idx;
			}
		}

		$excess = count( $matching_indices ) - self::MAX_RUNS_PER_URL;
		if ( $excess <= 0 ) {
			return;
		}

		for ( $i = 0; $i < $excess; ++$i ) {
			unset( $this->memory_rows[ $matching_indices[ $i ] ] );
		}
		$this->memory_rows = array_values( $this->memory_rows );
	}

	/**
	 * @param array<string, mixed> $row Raw database row.
	 * @return array<string, mixed>
	 */
	private function hydrate_row( array $row ): array {
		$score  = json_decode( (string) ( $row['pillar_scores'] ?? '{}' ), true );
		$checks = json_decode( (string) ( $row['checks_json'] ?? '[]' ), true );

		return array(
			'id'            => (int) ( $row['id'] ?? 0 ),
			'post_id'       => null !== ( $row['post_id'] ?? null ) ? (int) $row['post_id'] : null,
			'target_url'    => (string) ( $row['target_url'] ?? '' ),
			'run_id'        => (int) ( $row['run_id'] ?? 0 ),
			'scope'         => (string) ( $row['scope'] ?? 'homepage' ),
			'overall_score' => null !== ( $row['overall_score'] ?? null ) ? (int) $row['overall_score'] : null,
			'grade'         => $row['grade'] ?? null,
			'score'         => is_array( $score ) ? $score : array(),
			'checks'        => is_array( $checks ) ? $checks : array(),
			'created_at'    => (string) ( $row['created_at'] ?? '' ),
		);
	}

	private function encode_json( mixed $value ): string {
		if ( function_exists( 'wp_json_encode' ) ) {
			$encoded = wp_json_encode( $value );
			return is_string( $encoded ) ? $encoded : '[]';
		}
		$encoded = json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $encoded ) ? $encoded : '[]';
	}
}

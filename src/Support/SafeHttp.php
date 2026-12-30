<?php
/**
 * SSRF-Mitigated Home-Host HTTP Client.
 *
 * Honest boundary note: WordPress's wp_http_validate_url() does not pin DNS or
 * inspect all IPv6 local prefixes. SafeHttp minimizes SSRF exposure by strictly
 * restricting target URLs AND every manual redirect hop (redirection => 0) to
 * the site's own home_url() host, enforcing a 5 MB cap and 5s timeout.
 *
 * @package TimelygpAgentFriendly\Support
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Support;

final class SafeHttp {
	public const MAX_BYTES      = 5242880; // 5 MB.
	public const TIMEOUT_SEC    = 5;
	public const MAX_REDIRECTS  = 3;

	/** @var callable|null Optional transport override for unit tests. */
	private $transport;

	private string $home_url;

	/**
	 * @param string|null   $home_url  Override home URL (defaults to WordPress home_url('/')).
	 * @param callable|null $transport Optional callable(string $url, array $args): array.
	 */
	public function __construct( ?string $home_url = null, ?callable $transport = null ) {
		if ( null !== $home_url && '' !== trim( $home_url ) ) {
			$this->home_url = rtrim( trim( $home_url ), '/' ) . '/';
		} elseif ( function_exists( 'home_url' ) ) {
			$this->home_url = rtrim( (string) home_url( '/' ), '/' ) . '/';
		} else {
			$this->home_url = '';
		}

		$this->transport = $transport;
	}

	/**
	 * Return configured canonical home URL.
	 */
	public function get_home_url(): string {
		return $this->home_url;
	}

	/**
	 * Return scheme://host[:port] origin URL (RFC 9309 root for /robots.txt).
	 */
	public function get_origin_url(): string {
		$parts = $this->parse_url_parts( $this->home_url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return rtrim( $this->home_url, '/' );
		}
		$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		return strtolower( (string) $parts['scheme'] ) . '://' . strtolower( (string) $parts['host'] ) . $port;
	}

	/**
	 * Return subdirectory path of home_url() if installed in a subdirectory (e.g. "/blog"), or "".
	 */
	public function get_home_subdir(): string {
		$parts = $this->parse_url_parts( $this->home_url );
		$path  = isset( $parts['path'] ) ? trim( (string) $parts['path'], '/' ) : '';
		return '' !== $path ? '/' . $path : '';
	}

	/**
	 * Verify that a candidate URL uses http/https, has no embedded credentials,
	 * and matches the configured home_url() host (and port if explicitly set).
	 */
	public function is_same_home_host( string $url ): bool {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return false;
		}

		$parts      = $this->parse_url_parts( $trimmed );
		$home_parts = $this->parse_url_parts( $this->home_url );

		if ( empty( $parts ) || empty( $home_parts ) ) {
			return false;
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}

		$target_host = strtolower( (string) ( $parts['host'] ?? '' ) );
		$home_host   = strtolower( (string) ( $home_parts['host'] ?? '' ) );

		if ( '' === $target_host || $target_host !== $home_host ) {
			return false;
		}

		$target_port = isset( $parts['port'] ) ? (int) $parts['port'] : $this->default_port( $scheme );
		$home_scheme = strtolower( (string) ( $home_parts['scheme'] ?? 'https' ) );
		$home_port   = isset( $home_parts['port'] ) ? (int) $home_parts['port'] : $this->default_port( $home_scheme );

		return $target_port === $home_port;
	}

	/**
	 * Perform GET request restricted to home host, manually validating each redirect hop.
	 *
	 * @param string               $url  Target URL on home host.
	 * @param array<string, mixed> $args Optional extra headers.
	 * @return array{
	 *   ok: bool,
	 *   status: int,
	 *   headers: array<string, string>,
	 *   body: string,
	 *   final_url: string,
	 *   redirects: int,
	 *   error_code: string|null,
	 *   error_message: string|null
	 * }
	 */
	public function get( string $url, array $args = array() ): array {
		$current_url = trim( $url );

		if ( ! $this->is_same_home_host( $current_url ) ) {
			return array(
				'ok'            => false,
				'status'        => 0,
				'headers'       => array(),
				'body'          => '',
				'final_url'     => $current_url,
				'redirects'     => 0,
				'error_code'    => 'off_host_blocked',
				'error_message' => 'Target URL must belong to the site home host.',
			);
		}

		$timeout = isset( $args['timeout'] ) && is_numeric( $args['timeout'] )
			? max( 1, min( self::TIMEOUT_SEC, (int) ceil( (float) $args['timeout'] ) ) )
			: self::TIMEOUT_SEC;

		// Match WordPress core loopback SSL behavior (WP_Site_Health / WP-Cron).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress loopback SSL verification filter.
		$sslverify = function_exists( 'apply_filters' ) ? (bool) apply_filters( 'https_local_ssl_verify', false ) : true;

		$hops = 0;
		while ( true ) {
			$req_args = array(
				'timeout'             => $timeout,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'sslverify'           => $sslverify,
				'headers'             => array_merge(
					array(
						'User-Agent' => 'TimelygpAgentFriendlyLocalAudit/' . ( defined( 'TIMELYGP_AGENT_FRIENDLY_VERSION' ) ? TIMELYGP_AGENT_FRIENDLY_VERSION : '0.1.0' ) . ' (+' . $this->home_url . ')',
						'Accept'     => 'text/html,application/xhtml+xml,text/plain;q=0.9,*/*;q=0.8',
					),
					isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array()
				),
			);

			$raw = $this->dispatch( $current_url, $req_args );

			if ( ! empty( $raw['error_code'] ) ) {
				return array(
					'ok'            => false,
					'status'        => 0,
					'headers'       => array(),
					'body'          => '',
					'final_url'     => $current_url,
					'redirects'     => $hops,
					'error_code'    => (string) $raw['error_code'],
					'error_message' => (string) ( $raw['error_message'] ?? 'HTTP transport error.' ),
				);
			}

			$status  = (int) ( $raw['status'] ?? 0 );
			$headers = $this->normalize_headers( is_array( $raw['headers'] ?? null ) ? $raw['headers'] : array() );
			$body    = substr( (string) ( $raw['body'] ?? '' ), 0, self::MAX_BYTES );

			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) && ! empty( $headers['location'] ) ) {
				if ( $hops >= self::MAX_REDIRECTS ) {
					return array(
						'ok'            => false,
						'status'        => $status,
						'headers'       => $headers,
						'body'          => '',
						'final_url'     => $current_url,
						'redirects'     => $hops,
						'error_code'    => 'too_many_redirects',
						'error_message' => 'Maximum redirect hops exceeded.',
					);
				}

				$next_url = $this->resolve_redirect_url( $current_url, $headers['location'] );
				if ( ! $this->is_same_home_host( $next_url ) ) {
					return array(
						'ok'            => false,
						'status'        => $status,
						'headers'       => $headers,
						'body'          => '',
						'final_url'     => $current_url,
						'redirects'     => $hops,
						'error_code'    => 'blocked_off_host_redirect',
						'error_message' => 'Redirect target left the site home host and was blocked.',
					);
				}

				$current_url = $next_url;
				++$hops;
				continue;
			}

			return array(
				'ok'            => $status > 0,
				'status'        => $status,
				'headers'       => $headers,
				'body'          => $body,
				'final_url'     => $current_url,
				'redirects'     => $hops,
				'error_code'    => null,
				'error_message' => null,
			);
		}
	}

	/**
	 * Dispatch single HTTP request via injected test callable or wp_safe_remote_get.
	 *
	 * @param string               $url  Request URL.
	 * @param array<string, mixed> $args Request options.
	 * @return array<string, mixed>
	 */
	private function dispatch( string $url, array $args ): array {
		if ( null !== $this->transport ) {
			return (array) call_user_func( $this->transport, $url, $args );
		}

		if ( ! function_exists( 'wp_safe_remote_get' ) ) {
			return array(
				'error_code'    => 'wp_http_unavailable',
				'error_message' => 'wp_safe_remote_get is unavailable in this environment.',
			);
		}

		$response = wp_safe_remote_get( $url, $args );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return array(
				'error_code'    => (string) $response->get_error_code(),
				'error_message' => (string) $response->get_error_message(),
			);
		}

		$status     = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
		$body       = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $response ) : '';
		$raw_header = function_exists( 'wp_remote_retrieve_headers' ) ? wp_remote_retrieve_headers( $response ) : array();

		$headers_arr = array();
		if ( is_object( $raw_header ) && method_exists( $raw_header, 'getAll' ) ) {
			$headers_arr = (array) $raw_header->getAll();
		} elseif ( is_iterable( $raw_header ) ) {
			foreach ( $raw_header as $k => $v ) {
				$headers_arr[ (string) $k ] = $v;
			}
		}

		return array(
			'status'  => $status,
			'headers' => $headers_arr,
			'body'    => $body,
		);
	}

	/**
	 * Resolve relative or absolute Location header against base URL.
	 */
	private function resolve_redirect_url( string $base_url, string $location ): string {
		$loc = trim( $location );
		if ( '' === $loc ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $loc ) ) {
			return $loc;
		}

		$base = $this->parse_url_parts( $base_url );
		if ( empty( $base['scheme'] ) || empty( $base['host'] ) ) {
			return '';
		}

		$origin = $base['scheme'] . '://' . $base['host'] . ( isset( $base['port'] ) ? ':' . (int) $base['port'] : '' );

		if ( str_starts_with( $loc, '//' ) ) {
			return $base['scheme'] . ':' . $loc;
		}

		if ( str_starts_with( $loc, '/' ) ) {
			return $origin . $loc;
		}

		$base_path = isset( $base['path'] ) ? (string) $base['path'] : '/';
		$dir       = rtrim( str_replace( '\\', '/', dirname( $base_path ) ), '/' );

		return $origin . $dir . '/' . $loc;
	}

	/**
	 * Parse URL via wp_parse_url.
	 *
	 * @return array<string, mixed>
	 */
	private function parse_url_parts( string $url ): array {
		$parsed = wp_parse_url( $url );
		return is_array( $parsed ) ? $parsed : array();
	}

	/**
	 * Normalize headers to lowercase keys with string values.
	 *
	 * @param array<string, mixed> $headers Raw headers.
	 * @return array<string, string>
	 */
	private function normalize_headers( array $headers ): array {
		$out = array();
		foreach ( $headers as $k => $v ) {
			$key = strtolower( trim( (string) $k ) );
			if ( is_array( $v ) ) {
				$out[ $key ] = implode( ', ', array_map( 'strval', $v ) );
			} else {
				$out[ $key ] = (string) $v;
			}
		}
		return $out;
	}

	private function default_port( string $scheme ): int {
		return 'http' === $scheme ? 80 : 443;
	}

	/**
	 * Whether a SafeHttp response represents a transport/connection/timeout failure
	 * (as opposed to an HTTP response status or an intentional policy rejection).
	 *
	 * @param array<string, mixed> $response Result from SafeHttp::get().
	 */
	public static function is_transport_failure( array $response ): bool {
		if ( ! empty( $response['ok'] ) || (int) ( $response['status'] ?? 0 ) > 0 ) {
			return false;
		}
		$code = (string) ( $response['error_code'] ?? '' );
		return ! in_array( $code, array( 'off_host_blocked', 'too_many_redirects', 'blocked_off_host_redirect' ), true );
	}
}

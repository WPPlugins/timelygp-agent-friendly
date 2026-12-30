<?php
/**
 * Fail-Closed Public Content Gate.
 *
 * Ensures unpublished, password-protected, noindex, WooCommerce system pages,
 * or membership/LMS-restricted content is never exposed in /llms.txt or any
 * public output—and always evaluates the_content as logged-out user ID 0.
 *
 * @package TimelygpAgentFriendly\Modules
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Modules;

use TimelygpAgentFriendly\Support\TextSanitizer;

final class PublicGate {
	/**
	 * Post types that must never be exported publicly.
	 */
	private const EXCLUDED_POST_TYPES = array(
		'attachment',
		'revision',
		'nav_menu_item',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_navigation',
		'shop_order',
		'shop_order_refund',
		'shop_coupon',
		'shop_order_placehold',
	);

	/**
	 * Determine whether a post is strictly public and safe to include in public AI outputs.
	 *
	 * @param object               $post         WP_Post-like object.
	 * @param array<string, mixed> $env_override Optional test overrides (blog_public, active_membership, post_meta, options).
	 */
	public function is_post_public( object $post, array $env_override = array() ): bool {
		// 1. Global search/indexing discouragement (Settings -> Reading -> Discourage search engines).
		$blog_public = array_key_exists( 'blog_public', $env_override )
			? (string) $env_override['blog_public']
			: ( function_exists( 'get_option' ) ? (string) get_option( 'blog_public', '1' ) : '1' );

		if ( '0' === $blog_public ) {
			return false;
		}

		// 2. Must be published with no password.
		$status   = isset( $post->post_status ) ? (string) $post->post_status : '';
		$password = isset( $post->post_password ) ? (string) $post->post_password : '';
		if ( 'publish' !== $status || '' !== $password ) {
			return false;
		}

		// 3. Post type checks.
		$post_type = isset( $post->post_type ) ? strtolower( (string) $post->post_type ) : '';
		if ( '' === $post_type || in_array( $post_type, self::EXCLUDED_POST_TYPES, true ) ) {
			return false;
		}

		if ( function_exists( 'is_post_type_viewable' ) && ! isset( $env_override['skip_wp_post_type_check'] ) ) {
			if ( ! is_post_type_viewable( $post_type ) ) {
				return false;
			}
		}

		$post_id = isset( $post->ID ) ? (int) $post->ID : 0;
		if ( $post_id <= 0 ) {
			return false;
		}

		// 4. Exclude WooCommerce Cart, Checkout, and My Account pages (Woo uses wp_robots, not post meta).
		if ( $this->is_woocommerce_system_page( $post_id, $post, $env_override ) ) {
			return false;
		}

		// 5. Fail closed when Membership or LMS plugins are active without an explicit verified adapter.
		if ( $this->has_unadapted_membership_or_lms( $post_id, $post_type, $env_override ) ) {
			return false;
		}

		// 6. Respect SEO plugin post-level and post-type-level noindex settings.
		if ( $this->is_post_marked_noindex( $post_id, $post_type, $env_override ) ) {
			return false;
		}

		$is_public = true;
		if ( function_exists( 'apply_filters' ) ) {
			$is_public = (bool) apply_filters( 'timelygp_agent_friendly_is_post_public', $is_public, $post_id );
		}

		return $is_public;
	}

	/**
	 * Render clean plain-text summary of a verified public post strictly as logged-out user 0.
	 *
	 * Never renders comments or reviews, and refuses to build caches during admin page views
	 * unless running inside WP-Cron or CLI.
	 *
	 * @param object               $post         WP_Post-like object.
	 * @param int                  $max_chars    Max plain-text characters.
	 * @param array<string, mixed> $env_override Optional test overrides.
	 */
	public function render_public_summary( object $post, int $max_chars = 220, array $env_override = array() ): string {
		if ( ! $this->is_post_public( $post, $env_override ) ) {
			return '';
		}

		// Never build persistent public content from an interactive admin request context.
		if ( empty( $env_override['allow_in_test'] ) && $this->is_interactive_admin_request() ) {
			return '';
		}

		$previous_user_id = 0;
		$can_switch_user  = function_exists( 'get_current_user_id' ) && function_exists( 'wp_set_current_user' );

		if ( $can_switch_user ) {
			$previous_user_id = (int) get_current_user_id();
			if ( 0 !== $previous_user_id ) {
				wp_set_current_user( 0 );
			}
		}

		try {
			$excerpt = isset( $post->post_excerpt ) ? trim( (string) $post->post_excerpt ) : '';
			if ( '' !== $excerpt ) {
				return TextSanitizer::sanitize_plain_line( $excerpt, $max_chars );
			}

			$raw_content = isset( $post->post_content ) ? (string) $post->post_content : '';
			if ( function_exists( 'apply_filters' ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying core WordPress the_content filter.
				$rendered = (string) apply_filters( 'the_content', $raw_content );
			} else {
				$rendered = $raw_content;
			}

			$visible = TextSanitizer::extract_visible_text( $rendered );
			return TextSanitizer::truncate( $visible, $max_chars );
		} finally {
			if ( $can_switch_user && 0 !== $previous_user_id ) {
				wp_set_current_user( $previous_user_id );
			}
		}
	}

	/**
	 * Detect active Membership or LMS plugins. Fails closed unless an explicit
	 * adapter confirms via filter that a specific post is unrestricted.
	 *
	 * @return string[] List of detected membership/LMS plugin names.
	 */
	public function detect_membership_lms_plugins( array $env_override = array() ): array {
		if ( isset( $env_override['membership_plugins'] ) && is_array( $env_override['membership_plugins'] ) ) {
			return array_values( array_map( 'strval', $env_override['membership_plugins'] ) );
		}

		$detected = array();

		if ( defined( 'MEPR_VERSION' ) || class_exists( 'MeprRule' ) ) {
			$detected[] = 'MemberPress';
		}
		if ( defined( 'PMPRO_VERSION' ) || function_exists( 'pmpro_has_membership_access' ) ) {
			$detected[] = 'Paid Memberships Pro';
		}
		if ( class_exists( 'WC_Memberships' ) || function_exists( 'wc_memberships' ) ) {
			$detected[] = 'WooCommerce Memberships';
		}
		if ( defined( 'RCP_PLUGIN_VERSION' ) || function_exists( 'rcp_user_can_access' ) ) {
			$detected[] = 'Restrict Content Pro';
		}
		if ( defined( 'SFWD_LMS_VERSION' ) || class_exists( 'SFWD_LMS' ) ) {
			$detected[] = 'LearnDash';
		}
		if ( defined( 'LLMS_PLUGIN_FILE' ) || class_exists( 'LifterLMS' ) ) {
			$detected[] = 'LifterLMS';
		}
		if ( defined( 'TUTOR_VERSION' ) ) {
			$detected[] = 'Tutor LMS';
		}
		if ( class_exists( 'Sensei_Main' ) ) {
			$detected[] = 'Sensei LMS';
		}

		return $detected;
	}

	private function has_unadapted_membership_or_lms( int $post_id, string $post_type, array $env_override ): bool {
		$plugins = $this->detect_membership_lms_plugins( $env_override );
		if ( empty( $plugins ) ) {
			return false;
		}

		// Allow future verified adapter to explicitly vouch for an unrestricted public post;
		// default is 'fail_closed' so private/paid content never leaks by accident.
		$decision = 'fail_closed';
		if ( function_exists( 'apply_filters' ) ) {
			$decision = (string) apply_filters( 'timelygp_agent_friendly_membership_post_access', 'fail_closed', $post_id, $post_type, $plugins );
		}

		return 'verified_public' !== $decision;
	}

	private function is_woocommerce_system_page( int $post_id, object $post, array $env_override ): bool {
		$system_ids = array();

		if ( isset( $env_override['woo_system_page_ids'] ) && is_array( $env_override['woo_system_page_ids'] ) ) {
			$system_ids = array_map( 'intval', $env_override['woo_system_page_ids'] );
		} else {
			if ( function_exists( 'wc_get_page_id' ) ) {
				foreach ( array( 'cart', 'checkout', 'myaccount' ) as $slug ) {
					$id = (int) wc_get_page_id( $slug );
					if ( $id > 0 ) {
						$system_ids[] = $id;
					}
				}
			} elseif ( function_exists( 'get_option' ) ) {
				foreach ( array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $opt ) {
					$id = (int) get_option( $opt, 0 );
					if ( $id > 0 ) {
						$system_ids[] = $id;
					}
				}
			}
		}

		if ( in_array( $post_id, $system_ids, true ) ) {
			return true;
		}

		// Also catch duplicate/demo-imported WooCommerce system pages by block or shortcode signature.
		$content = isset( $post->post_content ) ? (string) $post->post_content : '';
		if ( '' !== $content && 1 === preg_match( '/(?:\[woocommerce_(?:cart|checkout|my_account)\b|wp:woocommerce\/(?:cart|checkout|classic-shortcode)\b)/i', $content ) ) {
			return true;
		}

		return false;
	}

	private function is_post_marked_noindex( int $post_id, string $post_type, array $env_override ): bool {
		$meta = $env_override['post_meta'][ $post_id ] ?? null;

		// 1. Yoast SEO post-level & post-type default.
		$yoast_post = is_array( $meta ) && array_key_exists( '_yoast_wpseo_meta-robots-noindex', $meta )
			? (string) $meta['_yoast_wpseo_meta-robots-noindex']
			: ( function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) : '' );

		if ( '1' === $yoast_post ) {
			return true;
		}
		if ( '2' !== $yoast_post ) {
			$yoast_titles = $env_override['options']['wpseo_titles']
				?? ( function_exists( 'get_option' ) ? get_option( 'wpseo_titles', array() ) : array() );
			if ( is_array( $yoast_titles ) && ! empty( $yoast_titles[ 'noindex-' . $post_type ] ) ) {
				return true;
			}
		}

		// 2. Rank Math post-level & post-type default.
		$rm_robots = is_array( $meta ) && array_key_exists( 'rank_math_robots', $meta )
			? $meta['rank_math_robots']
			: ( function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, 'rank_math_robots', true ) : null );

		if ( is_array( $rm_robots ) && in_array( 'noindex', $rm_robots, true ) ) {
			return true;
		}
		if ( empty( $rm_robots ) ) {
			$rm_titles = $env_override['options']['rank-math-options-titles']
				?? ( function_exists( 'get_option' ) ? get_option( 'rank-math-options-titles', array() ) : array() );
			if ( is_array( $rm_titles ) && ! empty( $rm_titles[ 'pt_' . $post_type . '_custom_robots' ] ) ) {
				$pt_robots = $rm_titles[ 'pt_' . $post_type . '_robots' ] ?? array();
				if ( is_array( $pt_robots ) && in_array( 'noindex', $pt_robots, true ) ) {
					return true;
				}
			}
		}

		// 3. All in One SEO (AIOSEO 4/5 custom table API + legacy postmeta fallback).
		if ( $this->is_aioseo_marked_noindex( $post_id, $post_type, $meta, $env_override ) ) {
			return true;
		}

		// 4. SEOPress post meta.
		$seopress_noindex = is_array( $meta ) && array_key_exists( '_seopress_robots_index', $meta )
			? (string) $meta['_seopress_robots_index']
			: ( function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_seopress_robots_index', true ) : '' );
		if ( 'yes' === strtolower( $seopress_noindex ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Inspect AIOSEO 4/5 custom table & dynamic search-appearance options via aioseo() API,
	 * with deterministic test override support and legacy postmeta fallback.
	 *
	 * @param int                  $post_id      Post ID.
	 * @param string               $post_type    Lowercase post type.
	 * @param mixed                $meta         Optional post_meta override row.
	 * @param array<string, mixed> $env_override Optional test overrides.
	 */
	private function is_aioseo_marked_noindex( int $post_id, string $post_type, mixed $meta, array $env_override ): bool {
		// Deterministic test override matching AIOSEO 4/5 aioseo_posts & postTypes semantics.
		if ( isset( $env_override['aioseo_posts'][ $post_id ] ) && is_array( $env_override['aioseo_posts'][ $post_id ] ) ) {
			$row = $env_override['aioseo_posts'][ $post_id ];
			if ( array_key_exists( 'robots_default', $row ) && ! $row['robots_default'] ) {
				return ! empty( $row['robots_noindex'] );
			}
		}
		if ( isset( $env_override['aioseo_post_types'][ $post_type ] ) && is_array( $env_override['aioseo_post_types'][ $post_type ] ) ) {
			$pt_cfg = $env_override['aioseo_post_types'][ $post_type ];
			if ( array_key_exists( 'show', $pt_cfg ) && ! $pt_cfg['show'] ) {
				return true;
			}
			if ( ! empty( $pt_cfg['robots_noindex'] ) ) {
				return true;
			}
		}

		if ( function_exists( 'aioseo' ) ) {
			$aio = aioseo();
			if ( is_object( $aio ) ) {
				if ( isset( $aio->meta ) && is_object( $aio->meta ) && isset( $aio->meta->metaData ) && is_object( $aio->meta->metaData ) && method_exists( $aio->meta->metaData, 'getMetaData' ) ) {
					$aio_meta = $aio->meta->metaData->getMetaData( $post_id );
					if ( is_object( $aio_meta ) && isset( $aio_meta->robots_default ) && ! $aio_meta->robots_default ) {
						return ! empty( $aio_meta->robots_noindex );
					}
				}

				if ( isset( $aio->dynamicOptions ) && is_object( $aio->dynamicOptions ) && method_exists( $aio->dynamicOptions, 'noConflict' ) ) {
					$dyn = $aio->dynamicOptions->noConflict();
					if ( is_object( $dyn ) && isset( $dyn->searchAppearance->postTypes ) && is_object( $dyn->searchAppearance->postTypes ) && method_exists( $dyn->searchAppearance->postTypes, 'has' ) && $dyn->searchAppearance->postTypes->has( $post_type ) ) {
						$pt_opt = $dyn->searchAppearance->postTypes->{$post_type};
						if ( is_object( $pt_opt ) ) {
							if ( isset( $pt_opt->show ) && ! $pt_opt->show ) {
								return true;
							}
							if ( isset( $pt_opt->advanced->robotsMeta ) && is_object( $pt_opt->advanced->robotsMeta ) && isset( $pt_opt->advanced->robotsMeta->default ) && ! $pt_opt->advanced->robotsMeta->default && ! empty( $pt_opt->advanced->robotsMeta->noindex ) ) {
								return true;
							}
						}
					}
				}
			}
		}

		foreach ( array( '_aioseo_noindex', '_aioseop_noindex' ) as $legacy_key ) {
			$val = is_array( $meta ) && array_key_exists( $legacy_key, $meta )
				? (string) $meta[ $legacy_key ]
				: ( function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, $legacy_key, true ) : '' );
			if ( in_array( strtolower( $val ), array( '1', 'true', 'on', 'yes' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	private function is_interactive_admin_request(): bool {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		return function_exists( 'is_admin' ) && is_admin();
	}
}

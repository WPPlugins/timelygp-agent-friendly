<?php
/**
 * Best-Effort HTML & Unicode Sanitizer.
 *
 * IMPORTANT SECURITY NOTE: This class is a best-effort structural filter, NOT a
 * guarantee against indirect prompt injection (visible body text can always carry
 * adversarial prose). It removes hidden DOM subtrees, invisible tag/bidi control
 * characters, and Markdown link-injection characters in titles while strictly
 * preserving Bengali U+200C (ZWNJ) and U+200D (ZWJ).
 *
 * @package TimelygpAgentFriendly\Support
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Support;

final class TextSanitizer {
	/**
	 * Strip Unicode Tag characters, Bidi controls, and zero-width characters,
	 * while strictly preserving U+200C (ZWNJ) and U+200D (ZWJ) for Bengali text.
	 */
	public static function strip_invisible_controls( string $text ): string {
		if ( '' === $text ) {
			return '';
		}

		// Strip ASCII C0 controls except \t (\x09), \n (\x0A), \r (\x0D), plus DEL (\x7F).
		$clean = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
		if ( null === $clean ) {
			$clean = $text;
		}

		// Strip Unicode Tags (E0000-E007F), Bidi controls (202A-202E, 2066-2069, 061C, 200E, 200F),
		// and invisible joiners/BOM (200B ZWSP, 2060 WJ, FEFF BOM).
		// NOTE: U+200C (ZWNJ) and U+200D (ZWJ) are intentionally NOT in this character class!
		$unicode_clean = preg_replace(
			'/[\x{061C}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}\x{E0000}-\x{E007F}]/u',
			'',
			$clean
		);

		return null !== $unicode_clean ? $unicode_clean : $clean;
	}

	/**
	 * Remove HTML comments, non-visible containers (<script>, <style>, <template>,
	 * <noscript>, <svg>, <iframe>), and elements marked hidden / aria-hidden="true"
	 * or inline display:none / visibility:hidden / opacity:0 / font-size:0.
	 */
	public static function strip_hidden_html( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		// 1. Remove HTML comments.
		$work = preg_replace( '/<!--[\s\S]*?-->/', '', $html ) ?? $html;

		// 2. Remove non-content raw containers first.
		$work = preg_replace(
			'#<(script|style|template|noscript|svg|iframe)\b[^>]*>[\s\S]*?</\1>#i',
			' ',
			$work
		) ?? $work;

		// 3. Use WP_HTML_Processor when running inside WordPress 6.2+, otherwise UTF-8 token walker.
		if ( class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return self::strip_hidden_via_token_walker( $work, true );
		}

		return self::strip_hidden_via_token_walker( $work, false );
	}

	/**
	 * Walk HTML tags in UTF-8 without corrupting multibyte text (unlike DOMDocument::loadHTML)
	 * and drop subtrees rooted at hidden / aria-hidden="true" / inline-hidden elements.
	 */
	private static function strip_hidden_via_token_walker( string $html, bool $has_wp_processor ): string {
		$void_tags = array(
			'area'   => true,
			'base'   => true,
			'br'     => true,
			'col'    => true,
			'embed'  => true,
			'hr'     => true,
			'img'    => true,
			'input'  => true,
			'link'   => true,
			'meta'   => true,
			'param'  => true,
			'source' => true,
			'track'  => true,
			'wbr'    => true,
		);

		$tokens = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $tokens ) {
			return $html;
		}

		$out         = '';
		$skip_stack  = array();

		foreach ( $tokens as $token ) {
			if ( '' === $token ) {
				continue;
			}

			if ( '<' !== $token[0] ) {
				if ( empty( $skip_stack ) ) {
					$out .= $token;
				}
				continue;
			}

			// Closing tag.
			if ( preg_match( '/^<\s*\/\s*([a-zA-Z0-9:-]+)/', $token, $close_match ) ) {
				$tag_name = strtolower( $close_match[1] );
				if ( ! empty( $skip_stack ) ) {
					$top_idx = count( $skip_stack ) - 1;
					if ( $skip_stack[ $top_idx ] === $tag_name ) {
						array_pop( $skip_stack );
					}
					continue;
				}
				$out .= $token;
				continue;
			}

			// Opening or self-closing tag.
			if ( preg_match( '/^<\s*([a-zA-Z0-9:-]+)/', $token, $open_match ) ) {
				$tag_name     = strtolower( $open_match[1] );
				$self_closing = isset( $void_tags[ $tag_name ] ) || (bool) preg_match( '/\/\s*>$/', $token );

				if ( ! empty( $skip_stack ) ) {
					if ( ! $self_closing ) {
						$skip_stack[] = $tag_name;
					}
					continue;
				}

				if ( self::is_opening_tag_hidden( $token, $has_wp_processor ) ) {
					if ( ! $self_closing ) {
						$skip_stack[] = $tag_name;
					}
					continue;
				}
			}

			if ( empty( $skip_stack ) ) {
				$out .= $token;
			}
		}

		return $out;
	}

	/**
	 * Determine if a single opening tag carries hidden, aria-hidden="true", or hidden inline CSS.
	 */
	private static function is_opening_tag_hidden( string $tag_html, bool $use_wp_processor ): bool {
		if ( $use_wp_processor && class_exists( '\WP_HTML_Tag_Processor' ) ) {
			$proc = new \WP_HTML_Tag_Processor( $tag_html );
			if ( $proc->next_tag() ) {
				if ( null !== $proc->get_attribute( 'hidden' ) ) {
					return true;
				}
				$aria_hidden = $proc->get_attribute( 'aria-hidden' );
				if ( is_string( $aria_hidden ) && 'true' === strtolower( trim( $aria_hidden ) ) ) {
					return true;
				}
				$style = $proc->get_attribute( 'style' );
				if ( is_string( $style ) && self::is_inline_style_hidden( $style ) ) {
					return true;
				}
			}
			return false;
		}

		// Standalone UTF-8 attribute check.
		if ( preg_match( '/\s+hidden(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?(?=[\s\/>])/i', $tag_html ) ) {
			return true;
		}
		if ( preg_match( '/\s+aria-hidden\s*=\s*(?:"true"|\'true\'|true)(?=[\s\/>])/i', $tag_html ) ) {
			return true;
		}
		if ( preg_match( '/\s+style\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag_html, $style_match ) ) {
			$style_val = '' !== $style_match[1] ? $style_match[1] : ( $style_match[2] ?? '' );
			if ( self::is_inline_style_hidden( $style_val ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Detect inline CSS rules commonly used to hide text from humans.
	 */
	private static function is_inline_style_hidden( string $style ): bool {
		$norm = strtolower( $style );
		if ( preg_match( '/(?:^|;)\s*display\s*:\s*none\b/', $norm ) ) {
			return true;
		}
		if ( preg_match( '/(?:^|;)\s*visibility\s*:\s*hidden\b/', $norm ) ) {
			return true;
		}
		if ( preg_match( '/(?:^|;)\s*opacity\s*:\s*0(?:\.0+)?\s*(?:!important)?\s*(?:;|$)/', $norm ) ) {
			return true;
		}
		if ( preg_match( '/(?:^|;)\s*font-size\s*:\s*0(?:px|rem|em|%)?\s*(?:!important)?\s*(?:;|$)/', $norm ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Extract visible plain text from HTML fragment, preserving Bengali ZWNJ/ZWJ.
	 */
	public static function extract_visible_text( string $html ): string {
		$visible_html = self::strip_hidden_html( $html );
		// Add spaces around block/tag boundaries before stripping tags.
		$spaced       = preg_replace( '/<[^>]+>/', ' ', $visible_html ) ?? $visible_html;
		$decoded      = html_entity_decode( $spaced, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$clean        = self::strip_invisible_controls( $decoded );
		$collapsed    = preg_replace( '/\s+/u', ' ', $clean ) ?? $clean;

		return trim( $collapsed );
	}

	/**
	 * Sanitize a single-line plain text string with max character length.
	 */
	public static function sanitize_plain_line( string $text, int $max_chars = 200 ): string {
		$stripped  = wp_strip_all_tags( $text );
		$decoded   = html_entity_decode( $stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$clean     = self::strip_invisible_controls( $decoded );
		$collapsed = trim( preg_replace( '/\s+/u', ' ', $clean ) ?? $clean );

		return self::truncate( $collapsed, $max_chars );
	}

	/**
	 * Escape Markdown link/control syntax in titles for safe inclusion in /llms.txt.
	 * Prevents Markdown link syntax in post titles from forging outbound links.
	 */
	public static function escape_markdown_title( string $title, int $max_chars = 160 ): string {
		$plain = self::sanitize_plain_line( $title, $max_chars );
		return strtr(
			$plain,
			array(
				'\\' => '\\\\',
				'['  => '\[',
				']'  => '\]',
				'('  => '\(',
				')'  => '\)',
				'<'  => '&lt;',
				'>'  => '&gt;',
			)
		);
	}

	/**
	 * Sanitize audit evidence snippet (<=300 chars, plain text, redacts emails & keys).
	 */
	public static function sanitize_evidence( string $evidence, int $max_chars = 300 ): string {
		if ( '' === trim( $evidence ) ) {
			return '';
		}

		$plain = self::sanitize_plain_line( $evidence, $max_chars * 2 );

		// Redact email addresses.
		$plain = preg_replace( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[redacted-email]', $plain ) ?? $plain;

		// Redact common bearer/API key patterns.
		$plain = preg_replace( '/\b(?:sk-[A-Za-z0-9_\-]{12,}|Bearer\s+[A-Za-z0-9._\-]{12,}|(?:api[_-]?key|token|secret|password)\s*[=:]\s*\S+)/i', '[redacted-secret]', $plain ) ?? $plain;

		return self::truncate( $plain, $max_chars );
	}

	/**
	 * UTF-8 safe truncation without splitting multibyte codepoints.
	 */
	public static function truncate( string $text, int $max_chars ): string {
		if ( $max_chars <= 0 ) {
			return '';
		}

		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
				return rtrim( mb_substr( $text, 0, max( 1, $max_chars - 1 ), 'UTF-8' ) ) . '…';
			}
			return $text;
		}

		if ( strlen( $text ) > $max_chars ) {
			return substr( $text, 0, max( 1, $max_chars - 3 ) ) . '...';
		}

		return $text;
	}
}

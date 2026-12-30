<?php
/**
 * Immutable Audit Check Result Value Object.
 *
 * @package TimelygpAgentFriendly\Api
 */

declare(strict_types=1);

namespace TimelygpAgentFriendly\Api;

use TimelygpAgentFriendly\Support\TextSanitizer;

final class CheckResult {
	public const STATUS_PASS           = 'pass';
	public const STATUS_FAIL           = 'fail';
	public const STATUS_NOT_APPLICABLE = 'not_applicable';
	public const STATUS_NOT_MEASURED   = 'not_measured';
	public const STATUS_EMERGING       = 'emerging';

	public const VALID_STATUSES = array(
		self::STATUS_PASS,
		self::STATUS_FAIL,
		self::STATUS_NOT_APPLICABLE,
		self::STATUS_NOT_MEASURED,
		self::STATUS_EMERGING,
	);

	public readonly string $id;
	public readonly string $title;
	public readonly string $pillar;
	public readonly string $status;

	/** @var array{blog:int, saas:int, woocommerce:int} */
	public readonly array $weights;
	public readonly bool $is_p0_cap;
	public readonly string $summary;
	public readonly string $evidence;
	public readonly string $fix_hint;
	public readonly ?string $fix_action;

	/**
	 * Construct sanitized immutable result.
	 *
	 * @param string                                   $id         Check ID.
	 * @param string                                   $title      Check title.
	 * @param string                                   $pillar     Pillar key.
	 * @param string                                   $status     Status constant.
	 * @param array{blog:int,saas:int,woocommerce:int} $weights    Profile weights.
	 * @param bool                                     $is_p0_cap  Whether measured fail caps score at 59.
	 * @param string                                   $summary    Plain-text human explanation.
	 * @param string                                   $evidence   Plain-text snippet (auto-sanitized, <=300 chars).
	 * @param string                                   $fix_hint   Actionable remediation guidance.
	 * @param string|null                              $fix_action Optional safe 1-click fix identifier.
	 */
	public function __construct(
		string $id,
		string $title,
		string $pillar,
		string $status,
		array $weights,
		bool $is_p0_cap,
		string $summary,
		string $evidence = '',
		string $fix_hint = '',
		?string $fix_action = null
	) {
		$this->id        = trim( $id );
		$this->title     = TextSanitizer::sanitize_plain_line( $title, 160 );
		$this->pillar    = in_array( $pillar, array( 'find', 'read', 'act', 'pay', 'emerging' ), true ) ? $pillar : 'read';
		$this->status    = in_array( $status, self::VALID_STATUSES, true ) ? $status : self::STATUS_NOT_MEASURED;
		$this->weights   = array(
			'blog'        => max( 0, (int) ( $weights['blog'] ?? 0 ) ),
			'saas'        => max( 0, (int) ( $weights['saas'] ?? 0 ) ),
			'woocommerce' => max( 0, (int) ( $weights['woocommerce'] ?? 0 ) ),
		);
		$this->is_p0_cap = $is_p0_cap;
		$this->summary   = TextSanitizer::sanitize_plain_line( $summary, 400 );
		$this->evidence  = TextSanitizer::sanitize_evidence( $evidence, 300 );
		$this->fix_hint  = TextSanitizer::sanitize_plain_line( $fix_hint, 500 );
		$this->fix_action = null !== $fix_action && '' !== trim( $fix_action ) ? preg_replace( '/[^a-z0-9_-]/', '', strtolower( $fix_action ) ) : null;
	}

	/**
	 * Build result directly from a CheckInterface instance.
	 */
	public static function from_check(
		CheckInterface $check,
		string $status,
		string $summary,
		string $evidence = '',
		string $fix_hint = '',
		?string $fix_action = null
	): self {
		return new self(
			$check->get_id(),
			$check->get_title(),
			$check->get_pillar(),
			$status,
			$check->get_weights(),
			$check->is_p0_cap(),
			$summary,
			$evidence,
			$fix_hint,
			$fix_action
		);
	}

	/**
	 * Export safe plain-text array for JSON/DB persistence.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'         => $this->id,
			'title'      => $this->title,
			'pillar'     => $this->pillar,
			'status'     => $this->status,
			'weights'    => $this->weights,
			'is_p0_cap'  => $this->is_p0_cap,
			'summary'    => $this->summary,
			'evidence'   => $this->evidence,
			'fix_hint'   => $this->fix_hint,
			'fix_action' => $this->fix_action,
		);
	}
}

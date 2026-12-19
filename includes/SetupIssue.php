<?php
/** An actionable wizard error with safe text for the administrator.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Carry the location of a configuration problem through the existing write locks. */
final class SetupIssue extends \DomainException {
	/** Create an issue from administrator-safe guidance.
	 *
	 * @param string $message Translated administrator guidance.
	 * @param string $section Wizard section, if known.
	 * @param string $field Input to focus, if applicable.
	 * @param string $title Optional short description of the failed check.
	 * @param bool   $diagnostic Whether Diagnostics can help resolve the issue.
	 * @param array  $conversion Administrator-safe engine list for the shared converter.
	 */
	public function __construct(
		string $message,
		public readonly string $section = '',
		public readonly string $field = '',
		public readonly string $title = '',
		public readonly bool $diagnostic = false,
		public readonly array $conversion = array()
	) {
		parent::__construct( $message );
	}

	/** Return only the information the wizard needs to display the error. */
	public function feedback() {
		return array(
			'message'    => $this->getMessage(),
			'section'    => $this->section,
			'field'      => $this->field,
			'title'      => $this->title,
			'diagnostic' => $this->diagnostic,
			'conversion' => $this->conversion,
		);
	}
}

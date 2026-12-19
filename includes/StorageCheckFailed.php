<?php
/** A known failure while preparing encrypted storage.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Give callers a stable reason without making exception text part of the interface. */
final class StorageCheckFailed extends \RuntimeException {
	/** Record a failed check and its existing internal message.
	 *
	 * @param string $reason Stable check identifier.
	 * @param string $message Existing storage diagnostic.
	 */
	public function __construct( public readonly string $reason, string $message ) {
		parent::__construct( $message );
	}
}

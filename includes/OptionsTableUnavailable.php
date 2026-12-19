<?php
/** WordPress settings cannot be saved in a transaction.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Distinguish an unavailable options table from a failure during the transaction. */
final class OptionsTableUnavailable extends \RuntimeException {}

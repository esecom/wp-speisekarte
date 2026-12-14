<?php
/**
 * Exception for concurrent saving.
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Somebody else has saved the menu in the meantime.
 */
class Conflict_Exception extends \RuntimeException {

	/**
	 * Current state.
	 *
	 * @var array
	 */
	public array $current;

	/**
	 * Constructor.
	 *
	 * @param array $current Current state.
	 */
	public function __construct( array $current ) {
		parent::__construct( 'conflict' );
		$this->current = $current;
	}
}

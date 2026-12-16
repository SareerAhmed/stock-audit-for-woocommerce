<?php
/**
 * Test helper: runs the ledger integrity check (`wp ext-sia verify`).
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Support;

use EXT_SIA\Services\Ledger\IntegrityCheck;

/**
 * Adds assertLedgerAddsUp() to a test case, and runs it after every test on
 * the products the test made (`$this->products`), unless the test breaks the
 * ledger on purpose and says so with ledgerMayNotAddUp().
 */
trait VerifiesLedger {

	/**
	 * Set by a test that breaks the ledger on purpose.
	 *
	 * @var string
	 */
	private $ledgerBrokenOnPurpose = '';

	/**
	 * Skips the end-of-test check for this test.
	 *
	 * @param string $why Why the ledger does not add up (shown nowhere; for the reader).
	 * @return void
	 */
	protected function ledgerMayNotAddUp( $why ) {
		$this->ledgerBrokenOnPurpose = $why;
	}

	/**
	 * After each passing test: the test's products' ledger adds up.
	 *
	 * @return void
	 */
	protected function assert_post_conditions() {
		parent::assert_post_conditions();
		if ( '' !== $this->ledgerBrokenOnPurpose || ! property_exists( $this, 'products' ) ) {
			return;
		}
		$ids = array();
		foreach ( (array) $this->products as $product ) {
			$ids[] = is_object( $product ) ? (int) $product->get_id() : (int) $product;
		}
		if ( $ids ) {
			$this->assertLedgerAddsUp( $ids, 'After ' . $this->getName() . ':' );
		}
	}

	/**
	 * Fails if the integrity check finds any problem for these products (and
	 * the counts and adjustments that include them).
	 *
	 * @param int[]  $products Product and variation ids.
	 * @param string $message  Extra failure message.
	 * @return void
	 */
	protected function assertLedgerAddsUp( array $products, $message = '' ) {
		$result = IntegrityCheck::run( array( 'products' => $products ) );
		$found  = array_values(
			array_filter(
				$result['violations'],
				static function ( $violation ) {
					return 7 !== $violation['check']; // Orphans are store-wide; other tests' data is not ours to judge.
				}
			)
		);
		$this->assertSame( array(), $found, trim( $message . ' The ledger does not add up (wp ext-sia verify).' ) );
	}

	/**
	 * Codes of the problems found for these products.
	 *
	 * @param int[] $products Product and variation ids.
	 * @return string[]
	 */
	protected function ledgerProblems( array $products ) {
		$result = IntegrityCheck::run( array( 'products' => $products ) );
		return array_values( array_unique( wp_list_pluck( $result['violations'], 'code' ) ) );
	}
}

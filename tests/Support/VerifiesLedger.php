<?php
/**
 * Test helper: runs the ledger integrity check (`wp ext-sia verify`).
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Support;

use EXT_SIA\Services\Ledger\IntegrityCheck;

/**
 * Adds assertLedgerAddsUp() to a test case.
 */
trait VerifiesLedger {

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
		$this->assertSame( array(), $found, trim( $message . ' The ledger does not add up.' ) );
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

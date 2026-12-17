<?php
/**
 * Stock count page (SPEC 7.3): the list of counts, or one count.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See CountScreenController::pageData().
 */

use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

View::adminEcho( $data['count'] ? 'count.counting' : 'count.list', $data );

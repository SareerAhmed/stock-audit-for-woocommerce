<?php
/**
 * REST: stock ledger
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Ledger\Correction;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LedgerController
 *
 * - GET  /ext-sia/v1/ledger                    filtered lines, newest first, cursor pages
 * - GET  /ext-sia/v1/ledger/totals             line count and net change for the filters
 * - GET  /ext-sia/v1/ledger/filter-options     values for the filter pickers
 * - GET  /ext-sia/v1/ledger/{id}               one line
 * - POST /ext-sia/v1/ledger/{id}/corrections   a correction line linked to {id}
 *
 * There is deliberately no route that edits or deletes a line (SPEC 7.1).
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class LedgerController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'ledger';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$read = $this->allowAny( array( Capabilities::VIEW_LEDGER ) );

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItems' ),
					'permission_callback' => $read,
					'args'                => $this->get_collection_params(),
				),
			)
		);

		$filter_args = $this->get_collection_params();
		unset( $filter_args['per_page'], $filter_args['cursor'], $filter_args['totals'] );
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/totals',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getTotals' ),
					'permission_callback' => $read,
					'args'                => $filter_args,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/filter-options',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getFilterOptions' ),
					'permission_callback' => $read,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				'args' => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItem' ),
					'permission_callback' => $read,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/corrections',
			array(
				'args' => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createCorrection' ),
					'permission_callback' => $this->allowAny( array( Capabilities::ADJUST_STOCK ) ),
					'args'                => array(
						'qty_change' => array(
							'description' => __( 'Quantity to add (positive) or remove (negative). 0 corrects only the reason or note.', 'stock-audit-for-woocommerce' ),
							'type'        => 'number',
							'default'     => 0,
						),
						'reason'     => array(
							'description' => __( 'Reason id or slug.', 'stock-audit-for-woocommerce' ),
							'type'        => array( 'integer', 'string' ),
						),
						'note'       => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Collection arguments: every LedgerQuery filter plus paging.
	 *
	 * @return array<string, mixed>
	 */
	public function get_collection_params() {
		$params = array();
		$types  = array(
			'ids'  => array( 'array', 'string' ),
			'keys' => array( 'array', 'string' ),
			'id'   => 'integer',
			// Flags (shrinkage, no_user, no_location) arrive as 1, "1", true or
			// "true": from links, from the admin pages (LedgerQuery::sanitize()
			// gives int 1) and from API clients.
			'flag' => 'boolean',
		);
		foreach ( LedgerQuery::FILTERS as $key => $kind ) {
			$params[ $key ] = array(
				'type' => isset( $types[ $kind ] ) ? $types[ $kind ] : 'string',
			);
		}
		$params['per_page'] = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => LedgerQuery::MAX_PER_PAGE,
			'default' => LedgerQuery::PER_PAGE,
		);
		$params['cursor']   = array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		);
		$params['totals']   = array(
			'description' => __( 'Also return the number of lines and the net quantity change for the filters.', 'stock-audit-for-woocommerce' ),
			'type'        => 'boolean',
			'default'     => false,
		);
		return $params;
	}

	/**
	 * Filtered lines.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function getItems( $request ) {
		$filters = LedgerQuery::sanitize( $request->get_params() );
		$page    = LedgerQuery::page( $filters, (int) $request['per_page'], (string) $request['cursor'] );
		$data    = array(
			'filters'     => (object) $filters,
			'lines'       => LedgerQuery::present( $page['lines'] ),
			'next_cursor' => $page['next_cursor'],
		);
		if ( $request['totals'] ) {
			$data['totals'] = LedgerQuery::totals( $filters );
		}
		return $this->respond( $data );
	}

	/**
	 * Line count and net quantity change. Separate from the list so a wide
	 * filter on a large ledger never slows the page itself.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function getTotals( $request ) {
		return $this->respond( LedgerQuery::totals( LedgerQuery::sanitize( $request->get_params() ) ) );
	}

	/**
	 * One line.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getItem( $request ) {
		$row = Correction::find( (int) $request['id'] );
		if ( ! $row ) {
			return new \WP_Error( 'ext_sia_ledger_not_found', __( 'Ledger line not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$lines = LedgerQuery::present( array( $row ) );
		return $this->respond( $lines[0] );
	}

	/**
	 * Values for the filter pickers.
	 *
	 * @return \WP_REST_Response
	 */
	public function getFilterOptions() {
		$options            = LedgerQuery::filterOptions();
		$options['reasons'] = array_map( array( ReasonRepository::class, 'toArray' ), ReasonRepository::all( null ) );

		$categories            = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 1000,
			)
		);
		$options['categories'] = array();
		if ( is_array( $categories ) ) {
			foreach ( $categories as $term ) {
				$options['categories'][] = array(
					'id'     => (int) $term->term_id,
					'name'   => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
					'parent' => (int) $term->parent,
				);
			}
		}
		return $this->respond( $options );
	}

	/**
	 * Writes a correction line.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function createCorrection( $request ) {
		$reason_id = null;
		if ( null !== $request['reason'] && '' !== $request['reason'] ) {
			$reason = ReasonRepository::resolve( $request['reason'] );
			if ( ! $reason ) {
				return new \WP_Error( 'ext_sia_reason_invalid', __( 'That reason does not exist.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$reason_id = (int) $reason->id;
		}

		$id = Correction::record(
			(int) $request['id'],
			array(
				'qty_change' => (float) $request['qty_change'],
				'reason_id'  => $reason_id,
				'note'       => (string) $request['note'],
			)
		);
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 'ext_sia_ledger_not_found' === $id->get_error_code() ? 404 : 400 ) );
			return $id;
		}
		LedgerQuery::flushOptions();

		$lines = LedgerQuery::present( array( Correction::find( $id ) ) );
		return $this->respond( $lines[0], 201 );
	}
}

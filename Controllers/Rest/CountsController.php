<?php
/**
 * REST: stock counts
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Counts\CountApplier;
use EXT_SIA\Services\Counts\CountBuilder;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountsController
 *
 * - GET  /ext-sia/v1/counts                         list (counters see only counts they may work on)
 * - POST /ext-sia/v1/counts                         create a draft (ext_sia_count_stock, BUILD-PLAN Q3)
 * - GET  /ext-sia/v1/counts/{id}                    one count with progress
 * - GET  /ext-sia/v1/counts/{id}/lines              lines; full detail only with ext_sia_approve
 * - POST /ext-sia/v1/counts/{id}/scans              one scan, or a batch from the offline queue
 * - POST /ext-sia/v1/counts/{id}/lines/{line}       set the counted quantity of a line
 * - POST /ext-sia/v1/counts/{id}/{open|pause|resume|finish}   ext_sia_count_stock
 * - POST /ext-sia/v1/counts/{id}/{assign|cancel|approve|apply|undo}   ext_sia_approve
 *
 * Blind mode: users without ext_sia_approve only ever get the counter view of
 * a line (CountSession::counterLine()), which has no expected or current
 * stock when the count is blind.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class CountsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'counts';

	/**
	 * Scans per request from the offline queue.
	 */
	const MAX_SCANS = 200;

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$count   = $this->allowAny( array( Capabilities::COUNT_STOCK ) );
		$read    = $this->allowAny( array( Capabilities::COUNT_STOCK, Capabilities::APPROVE ) );
		$approve = $this->allowAny( array( Capabilities::APPROVE ) );
		$id_args = array( 'id' => $this->idArg() );

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItems' ),
					'permission_callback' => $read,
					'args'                => array(
						'status'   => array(
							'type'    => array( 'array', 'string' ),
							'default' => array(),
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createItem' ),
					'permission_callback' => $count,
					'args'                => array(
						'title'         => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'kind'          => array(
							'type'    => 'string',
							'enum'    => CountBuilder::KINDS,
							'default' => 'full',
						),
						'scope'         => array(
							'type'    => 'object',
							'default' => array(),
						),
						'blind'         => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'note'          => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
						'sections'      => array(
							'type'    => 'object',
							'default' => array(),
						),
						'assign_to'     => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
						'scheduled_for' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'open'          => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/counters',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getCounters' ),
					'permission_callback' => $approve,
				),
			)
		);

		$plan_args = array();
		foreach ( \EXT_SIA\Services\Counts\CyclePlanner::defaults() as $key => $value ) {
			$plan_args[ $key ] = array( 'type' => is_bool( $value ) ? 'boolean' : ( is_int( $value ) ? 'integer' : 'string' ) );
		}
		register_rest_route(
			$this->namespace,
			'/cycle-plan',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getPlan' ),
					'permission_callback' => $approve,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'savePlan' ),
					'permission_callback' => $approve,
					'args'                => $plan_args,
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/cycle-plan/run',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'runPlan' ),
					'permission_callback' => $approve,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				'args' => $id_args,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItem' ),
					'permission_callback' => $read,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/lines',
			array(
				'args' => $id_args,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getLines' ),
					'permission_callback' => $read,
					'args'                => array(
						'status'   => array(
							'type'    => array( 'array', 'string' ),
							'default' => array(),
						),
						'section'  => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'mine'     => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'view'     => array(
							'type'    => 'string',
							'enum'    => array( 'full', 'counter' ),
							'default' => 'full',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 500,
							'default' => 100,
						),
					),
				),
			)
		);

		$scan = array(
			'client_uuid' => array(
				'type'      => 'string',
				'maxLength' => 64,
			),
			'code'        => array(
				'type'      => 'string',
				'maxLength' => 191,
			),
			'product_id'  => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'line_id'     => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'qty'         => array(
				'type'    => 'number',
				'minimum' => 0,
			),
			'mode'        => array(
				'type' => 'string',
				'enum' => array( 'add', 'set' ),
			),
			'device'      => array(
				'type'      => 'string',
				'maxLength' => 64,
			),
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/scans',
			array(
				'args' => $id_args,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'addScan' ),
					'permission_callback' => $count,
					'args'                => array_merge(
						$scan,
						array(
							'scans' => array(
								'type'     => 'array',
								'maxItems' => self::MAX_SCANS,
								'items'    => array(
									'type'       => 'object',
									'properties' => $scan,
								),
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/lines/(?P<line>[\d]+)',
			array(
				'args' => array_merge( $id_args, array( 'line' => $this->idArg() ) ),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'updateLine' ),
					'permission_callback' => $count,
					'args'                => array(
						'qty'         => array(
							'type'     => 'number',
							'minimum'  => 0,
							'required' => true,
						),
						'client_uuid' => array(
							'type'      => 'string',
							'maxLength' => 64,
						),
					),
				),
			)
		);

		$actions = array(
			'open'     => $count,
			'pause'    => $count,
			'resume'   => $count,
			'finish'   => $count,
			'assign'   => $approve,
			'schedule' => $approve,
			'cancel'   => $approve,
			'approve'  => $approve,
			'apply'    => $approve,
			'undo'     => $approve,
		);
		foreach ( $actions as $action => $permission ) {
			register_rest_route(
				$this->namespace,
				'/' . $this->rest_base . '/(?P<id>[\d]+)/' . $action,
				array(
					'args' => $id_args,
					array(
						'methods'             => \WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'action' . ucfirst( $action ) ),
						'permission_callback' => $permission,
						'args'                => $this->actionArgs( $action ),
					),
				)
			);
		}
	}

	/**
	 * Body arguments of an action.
	 *
	 * @param string $action Action.
	 * @return array<string, mixed>
	 */
	private function actionArgs( $action ) {
		if ( 'assign' === $action ) {
			return array(
				'user_id'  => array(
					'type'     => 'integer',
					'minimum'  => 0,
					'required' => true,
				),
				'line_ids' => array(
					'type'    => 'array',
					'items'   => array( 'type' => 'integer' ),
					'default' => array(),
				),
				'section'  => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
			);
		}
		if ( 'schedule' === $action ) {
			return array(
				'scheduled_for' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
			);
		}
		if ( 'approve' === $action ) {
			return array(
				'accept'    => array(
					// String first: WordPress would read "all" as a one-item list.
					'type'    => array( 'string', 'array' ),
					'default' => 'all',
				),
				'send_back' => array(
					'type'    => 'array',
					'items'   => array( 'type' => 'integer' ),
					'default' => array(),
				),
				'reason'    => array(
					'type'    => array( 'integer', 'string' ),
					'default' => 'count-correction',
				),
				'reasons'   => array(
					'type'    => 'object',
					'default' => array(),
				),
				'apply'     => array(
					'type'    => 'boolean',
					'default' => false,
				),
			);
		}
		return array();
	}

	/**
	 * List.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function getItems( $request ) {
		$status   = $request['status'];
		$status   = is_array( $status ) ? $status : array_filter( explode( ',', (string) $status ) );
		$result   = CountSession::query(
			array(
				'status'   => $status,
				'for_user' => current_user_can( Capabilities::APPROVE ) ? 0 : get_current_user_id(),
				'page'     => $request['page'],
				'per_page' => $request['per_page'],
			)
		);
		$response = $this->respond( array_map( array( $this, 'present' ), $result['items'] ) );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / $request['per_page'] ) ) );
		return $response;
	}

	/**
	 * One count.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getItem( $request ) {
		$row = $this->visible( $request['id'] );
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row ) );
	}

	/**
	 * Lines of a count.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getLines( $request ) {
		$row = $this->visible( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		// The count screen asks for the counter's view even for approvers, so a
		// blind count shows no stock there to anyone (SPEC 7.3).
		$full   = current_user_can( Capabilities::APPROVE ) && 'counter' !== $request['view'];
		$status = $request['status'];
		$status = is_array( $status ) ? $status : array_filter( explode( ',', (string) $status ) );
		$result = CountSession::lines(
			(int) $row->id,
			array(
				'status'   => $status,
				'section'  => $request['section'],
				'mine'     => $request['mine'] || ! current_user_can( Capabilities::APPROVE ),
				'user_id'  => get_current_user_id(),
				'page'     => $request['page'],
				'per_page' => $request['per_page'],
			)
		);
		$items  = array();
		foreach ( $result['items'] as $line ) {
			$items[] = $full ? $this->fullLine( $line ) : CountSession::counterLine( $line, $row );
		}
		$response = $this->respond( $items );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / $request['per_page'] ) ) );
		return $response;
	}

	/**
	 * Create a draft.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function createItem( $request ) {
		$row = CountSession::create(
			array(
				'title'         => $request['title'],
				'kind'          => $request['kind'],
				'scope'         => (array) $request['scope'],
				// A user who may only count is never shown stock (see
				// ProductsController::maySeeStock()), so their own counts are
				// blind: otherwise a count of their own would show it.
				'blind'         => ProductsController::maySeeStock() ? $request['blind'] : true,
				'note'          => $request['note'],
				'sections'      => (array) $request['sections'],
				'assign_to'     => current_user_can( Capabilities::APPROVE ) ? (int) $request['assign_to'] : 0,
				'scheduled_for' => $request['scheduled_for'],
				'open'          => $request['open'],
			),
			get_current_user_id()
		);
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row ), 201 );
	}

	/**
	 * One scan, or a batch of scans from the offline queue. A batch answers
	 * per scan, so the phone can drop the ones that were saved (or were
	 * already saved) and keep only those that failed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function addScan( $request ) {
		$row = $this->visible( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$fields = array( 'client_uuid', 'code', 'product_id', 'line_id', 'qty', 'mode', 'device' );
		$one    = function ( $scan ) use ( $request, $fields ) {
			$args = array();
			foreach ( $fields as $field ) {
				if ( isset( $scan[ $field ] ) ) {
					$args[ $field ] = $scan[ $field ];
				}
			}
			return CountSession::scan( (int) $request['id'], get_current_user_id(), $args );
		};

		if ( is_array( $request['scans'] ) ) {
			$results = array();
			foreach ( $request['scans'] as $scan ) {
				$result    = $one( (array) $scan );
				$results[] = is_wp_error( $result )
					? array(
						'client_uuid' => (string) ( $scan['client_uuid'] ?? '' ),
						'ok'          => false,
						'code'        => $result->get_error_code(),
						'message'     => $result->get_error_message(),
						'retry'       => in_array( $result->get_error_code(), array( 'ext_sia_count_paused' ), true ),
					)
					: array(
						'client_uuid' => (string) ( $scan['client_uuid'] ?? '' ),
						'ok'          => true,
						'duplicate'   => $result['duplicate'],
						'line'        => $result['line'],
					);
			}
			return $this->respond( array( 'results' => $results ) );
		}

		$params = array();
		foreach ( $fields as $field ) {
			if ( null !== $request[ $field ] ) {
				$params[ $field ] = $request[ $field ];
			}
		}
		return $this->respond( $one( $params ) );
	}

	/**
	 * Sets the counted quantity of a line (quantity mode, or entry of a
	 * paper count sheet).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function updateLine( $request ) {
		$row = $this->visible( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return $this->respond(
			CountSession::scan(
				(int) $request['id'],
				get_current_user_id(),
				array(
					'line_id'     => (int) $request['line'],
					'qty'         => $request['qty'],
					'mode'        => 'set',
					'client_uuid' => (string) $request['client_uuid'],
				)
			)
		);
	}

	/**
	 * Open a draft (one the user may see: see visible()).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionOpen( $request ) {
		$row = $this->visible( $request['id'] );
		return is_wp_error( $row ) ? $row : $this->presented( CountSession::open( (int) $row->id ) );
	}

	/**
	 * Pause (a count the user may see).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionPause( $request ) {
		$row = $this->visible( $request['id'] );
		return is_wp_error( $row ) ? $row : $this->presented( CountSession::pause( (int) $row->id ) );
	}

	/**
	 * Resume (a count the user may see).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionResume( $request ) {
		$row = $this->visible( $request['id'] );
		return is_wp_error( $row ) ? $row : $this->presented( CountSession::resume( (int) $row->id ) );
	}

	/**
	 * Finish counting (a count the user may see).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionFinish( $request ) {
		$row = $this->visible( $request['id'] );
		return is_wp_error( $row ) ? $row : $this->presented( CountSession::finish( (int) $row->id ) );
	}

	/**
	 * Schedule a draft to open later.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionSchedule( $request ) {
		$when = \EXT_SIA\Services\Counts\CountScheduler::parse( $request['scheduled_for'] );
		if ( null === $when ) {
			return CountSession::error( 'ext_sia_count_schedule', __( 'Choose a date and time in the future.', 'stock-audit-for-woocommerce' ) );
		}
		$done = \EXT_SIA\Services\Counts\CountScheduler::schedule( $request['id'], $when );
		return is_wp_error( $done ) ? $done : $this->presented( CountSession::find( $request['id'] ) );
	}

	/**
	 * People who can count, for assignment.
	 *
	 * @return \WP_REST_Response
	 */
	public function getCounters() {
		$users = get_users(
			array(
				'capability' => Capabilities::COUNT_STOCK,
				'fields'     => array( 'ID', 'display_name' ),
				'orderby'    => 'display_name',
				'number'     => 500,
			)
		);
		return $this->respond(
			array_map(
				function ( $user ) {
					return array(
						'id'   => (int) $user->ID,
						'name' => (string) $user->display_name,
					);
				},
				$users
			)
		);
	}

	/**
	 * The ABC plan with its groups and what is due now.
	 *
	 * @return \WP_REST_Response
	 */
	public function getPlan() {
		$plan = \EXT_SIA\Services\Counts\CyclePlanner::get();
		$due  = \EXT_SIA\Services\Counts\CyclePlanner::due( $plan );
		$next = \EXT_SIA\Core\Scheduler::next( \EXT_SIA\Services\Counts\CyclePlanner::HOOK );
		return $this->respond(
			array(
				'plan'     => $plan,
				'summary'  => $due['summary'],
				'due_now'  => count( $due['ids'] ),
				'next_run' => $next ? gmdate( 'c', $next ) : null,
			)
		);
	}

	/**
	 * Saves the ABC plan.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function savePlan( $request ) {
		$input = array();
		foreach ( array_keys( \EXT_SIA\Services\Counts\CyclePlanner::defaults() ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$input[ $key ] = $request[ $key ];
			}
		}
		$saved = \EXT_SIA\Services\Counts\CyclePlanner::save( $input );
		return is_wp_error( $saved ) ? $saved : $this->getPlan();
	}

	/**
	 * Creates the next cycle count now.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function runPlan() {
		$row = \EXT_SIA\Services\Counts\CyclePlanner::run( true );
		if ( null === $row ) {
			return CountSession::error( 'ext_sia_cycle_nothing_due', __( 'No products are due for counting.', 'stock-audit-for-woocommerce' ), 409 );
		}
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row ), 201 );
	}

	/**
	 * Cancel.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionCancel( $request ) {
		return $this->presented( CountSession::cancel( $request['id'] ) );
	}

	/**
	 * Assign lines to a counter.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionAssign( $request ) {
		$changed = CountSession::assign(
			$request['id'],
			(int) $request['user_id'],
			array(
				'line_ids' => (array) $request['line_ids'],
				'section'  => $request['section'],
			)
		);
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		$out          = $this->present( CountSession::find( $request['id'] ) );
		$out['lines'] = $changed;
		return $this->respond( $out );
	}

	/**
	 * Approve lines (and send others back); with apply=true, apply right
	 * away when every counted line is accepted.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionApprove( $request ) {
		$accept = $request['accept'];
		if ( ! is_array( $accept ) && 'all' !== $accept ) {
			$accept = array_filter( explode( ',', (string) $accept ) );
		}
		$row = CountSession::approve(
			$request['id'],
			get_current_user_id(),
			array(
				'accept'    => $accept,
				'send_back' => (array) $request['send_back'],
				'reason'    => $request['reason'],
				'reasons'   => (array) $request['reasons'],
			)
		);
		if ( ! is_wp_error( $row ) && $request['apply'] && 'approved' === $row->status ) {
			$row = CountApplier::apply( (int) $row->id, get_current_user_id() );
		}
		return $this->presented( $row );
	}

	/**
	 * Apply.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionApply( $request ) {
		return $this->presented( CountApplier::apply( $request['id'], get_current_user_id() ) );
	}

	/**
	 * Undo.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function actionUndo( $request ) {
		$row = CountApplier::undo( $request['id'], get_current_user_id() );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$out            = $this->present( $row );
		$out['skipped'] = array();
		foreach ( CountApplier::skippedOnUndo( (int) $row->id ) as $line ) {
			$out['skipped'][] = array(
				'product_id'     => (int) $line['product_id'],
				'applied_change' => (float) $line['applied_change'],
				'message'        => __( 'This product was deleted or no longer tracks stock, so its change cannot be restored.', 'stock-audit-for-woocommerce' ),
			);
		}
		return $this->respond( $out );
	}

	/**
	 * A count the current user may see: approvers see all; counters see
	 * counts they created and counts they may work on.
	 *
	 * @param int $id Count id.
	 * @return object|\WP_Error
	 */
	private function visible( $id ) {
		return CountSession::visibleTo( (int) $id, get_current_user_id() );
	}

	/**
	 * Response for a service result.
	 *
	 * @param object|\WP_Error $row Count.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function presented( $row ) {
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row ) );
	}

	/**
	 * API shape of a count.
	 *
	 * @param object $row Count.
	 * @return array<string, mixed>
	 */
	public function present( $row ) {
		$scope = json_decode( (string) $row->scope, true );
		return array(
			'id'            => (int) $row->id,
			'title'         => (string) $row->title,
			'kind'          => (string) $row->kind,
			'scope'         => is_array( $scope ) ? $scope : array(),
			'blind'         => (bool) (int) $row->blind,
			'status'        => (string) $row->status,
			'note'          => (string) $row->note,
			'line_count'    => (int) $row->line_count,
			'progress'      => CountSession::progress( (int) $row->id ),
			'source'        => CountApplier::source( $row ),
			'created_by'    => $this->userName( $row->created_by ),
			'approved_by'   => $row->approved_by ? $this->userName( $row->approved_by ) : '',
			'undone_by'     => $row->undone_by ? $this->userName( $row->undone_by ) : '',
			'created_at'    => mysql_to_rfc3339( $row->created_at ),
			'scheduled_for' => $row->scheduled_for ? mysql_to_rfc3339( $row->scheduled_for ) : null,
			'opened_at'     => $row->opened_at ? mysql_to_rfc3339( $row->opened_at ) : null,
			'finished_at'   => $row->finished_at ? mysql_to_rfc3339( $row->finished_at ) : null,
			'applied_at'    => $row->applied_at ? mysql_to_rfc3339( $row->applied_at ) : null,
			'undone_at'     => $row->undone_at ? mysql_to_rfc3339( $row->undone_at ) : null,
			'sections'      => CountSession::sections( (int) $row->id ),
			'sheet_url'     => \EXT_SIA\Services\Counts\CountSheetPdf::url( (int) $row->id ),
			'labels_url'    => \EXT_SIA\Services\Labels\LabelSheet::url( 'count', (int) $row->id ),
			'screen_url'    => admin_url( 'admin.php?page=' . \EXT_SIA\Controllers\CountScreenController::SLUG . '&count=' . (int) $row->id ),
			'event_id'      => $row->event_id ? (int) $row->event_id : null,
			'ledger_url'    => $row->event_id && current_user_can( Capabilities::VIEW_LEDGER ) ? \EXT_SIA\Services\Ledger\Labels::ledgerUrl( array( 'event' => (int) $row->event_id ) ) : '',
		);
	}

	/**
	 * Full detail of a line, for approvers.
	 *
	 * @param object $line Line.
	 * @return array<string, mixed>
	 */
	private function fullLine( $line ) {
		$product = wc_get_product( (int) $line->product_id );
		$outcome = CountSession::outcome( $line );
		$reason  = $line->reason_id ? ReasonRepository::find( (int) $line->reason_id ) : null;
		return array(
			'id'                => (int) $line->id,
			'product_id'        => (int) $line->product_id,
			'name'              => $product ? wp_strip_all_tags( $product->get_name() ) : '#' . (int) $line->product_id,
			'sku'               => $product ? (string) $product->get_sku( 'edit' ) : '',
			'section'           => (string) $line->section,
			'status'            => (string) $line->status,
			'assigned_to'       => $line->assigned_to ? (int) $line->assigned_to : null,
			'counted_by'        => $line->counted_by ? $this->userName( $line->counted_by ) : '',
			'counted_qty'       => null === $line->counted_qty ? null : (float) $line->counted_qty,
			'expected_at_count' => null === $line->expected_at_count ? null : (float) $line->expected_at_count,
			'counted_at'        => $line->counted_at ? mysql_to_rfc3339( $line->counted_at ) : null,
			'recount_by'        => $line->recount_by ? $this->userName( $line->recount_by ) : '',
			'recount_qty'       => null === $line->recount_qty ? null : (float) $line->recount_qty,
			'recount_expected'  => null === $line->recount_expected ? null : (float) $line->recount_expected,
			'final_qty'         => $outcome['counted'],
			'difference'        => $outcome['change'],
			'stock_quantity'    => $product && $product->managing_stock() ? (float) $product->get_stock_quantity( 'edit' ) : null,
			'reason_id'         => $line->reason_id ? (int) $line->reason_id : null,
			'reason'            => $reason ? (string) $reason->label : '',
			'result'            => (string) $line->result,
			'applied_change'    => null === $line->applied_change ? null : (float) $line->applied_change,
			'ledger_id'         => $line->ledger_id ? (int) $line->ledger_id : null,
			'undo_ledger_id'    => $line->undo_ledger_id ? (int) $line->undo_ledger_id : null,
		);
	}

	/**
	 * Display name.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	private function userName( $user_id ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : null;
		return $user ? $user->display_name : ( $user_id ? '#' . (int) $user_id : __( 'System', 'stock-audit-for-woocommerce' ) );
	}
}

<?php
/**
 * Advanced External Products for WooCommerce - AI Bulk Class
 *
 * "Find shops with AI" (A1) and "Name shops with AI" (A3) for many products: a bulk action on Products, a cost check
 * before the run, then background jobs through Action Scheduler, one product per job for Find shops (up to 30 shop rows
 * per job for Name shops), with progress, Stop, Retry and a result list on Products > Find shops with AI. Products
 * changed while they waited are skipped. Results are suggestions kept for 7 days in a transient per run: Find shops
 * results are reviewed in the product's Where to buy tab, names are added only when the merchant clicks Add names.
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_AI_Bulk' ) ) :

	/**
	 * Alg_WC_AEP_AI_Bulk class.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_AI_Bulk {

		/**
		 * Action Scheduler hook of a job.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const HOOK = 'alg_wc_aep_ai_run_job';

		/**
		 * Action Scheduler group.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const GROUP = 'alg-wc-aep-ai';

		/**
		 * Admin page slug (Products > Find shops with AI).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const PAGE = 'alg-wc-aep-ai-run';

		/**
		 * Option: the latest run ID.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const LAST_RUN = 'alg_wc_external_products_ai_last_run';

		/**
		 * Transient prefix of a run.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const RUN = 'alg_wc_aep_ai_run_';

		/**
		 * Admin-post action and nonce action of the run forms.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const ACTION = 'alg_wc_aep_ai_run';

		/**
		 * Bulk actions: job => action name.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const BULK = array(
			'find-shops' => 'alg_wc_aep_ai_find_shops',
			'name-shops' => 'alg_wc_aep_ai_name_shops',
		);

		/**
		 * Capability for bulk runs.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const CAP = 'manage_woocommerce';

		/**
		 * The AI.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_AI
		 */
		public $ai;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param Alg_WC_AEP_AI $ai The AI.
		 */
		public function __construct( $ai ) {
			$this->ai = $ai;
			add_action( self::HOOK, array( $this, 'run_job' ) );
			if ( is_admin() ) {
				add_filter( 'bulk_actions-edit-product', array( $this, 'add_bulk_actions' ) );
				add_filter( 'handle_bulk_actions-edit-product', array( $this, 'handle_bulk_action' ), 10, 3 );
				add_action( 'admin_notices', array( $this, 'render_confirm' ) );
				add_action( 'admin_menu', array( $this, 'add_page' ) );
				add_action( 'admin_menu', array( $this, 'hide_page' ), 999 );
				add_filter( 'admin_title', array( $this, 'admin_title' ), 10, 2 );
				add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_form' ) );
			}
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Runs.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get a run.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id Run ID.
		 *
		 * @return array|null
		 */
		public function get_run( $id ) {
			$id  = sanitize_key( (string) $id );
			$run = ( '' !== $id ? get_transient( self::RUN . $id ) : false );
			return ( is_array( $run ) && isset( $run['id'], $run['items'] ) ? $run : null );
		}

		/**
		 * Get the latest run.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array|null
		 */
		public function last_run() {
			return $this->get_run( (string) get_option( self::LAST_RUN, '' ) );
		}

		/**
		 * Save a run (kept for 7 days).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 */
		public function save_run( $run ) {
			set_transient( self::RUN . $run['id'], $run, WEEK_IN_SECONDS );
		}

		/**
		 * Change a run: read it again, apply the change and save it, so changes made meanwhile (Stop) are kept.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string   $id     Run ID.
		 * @param callable $change Gets the run, returns it changed.
		 *
		 * @return array|null The saved run.
		 */
		public function update_run( $id, $change ) {
			$run = $this->get_run( $id );
			if ( ! $run ) {
				return null;
			}
			$run = call_user_func( $change, $run );
			$this->save_run( $run );
			return $run;
		}

		/**
		 * Get a product's last change time.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param int $id Product ID.
		 *
		 * @return int
		 */
		public function modified( $id ) {
			clean_post_cache( $id );
			return (int) get_post_modified_time( 'U', true, $id );
		}

		/**
		 * Get the products a job can work on.
		 *
		 * Find shops: affiliate (External/Affiliate) products. Name shops: products with shop rows that have a link but
		 * no shop name or no button text.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job Job.
		 * @param array  $ids Product IDs.
		 *
		 * @return array `ids` (eligible), `left_out` (count), `rows` (rows to name).
		 */
		public function eligible( $job, $ids ) {
			$res = array(
				'ids'      => array(),
				'left_out' => 0,
				'rows'     => 0,
			);
			foreach ( array_unique( array_map( 'absint', (array) $ids ) ) as $id ) {
				$product = ( $id > 0 ? wc_get_product( $id ) : false );
				if ( ! $product || 'trash' === $product->get_status() || ! current_user_can( 'edit_post', $id ) ) {
					++$res['left_out'];
					continue;
				}
				if ( 'name-shops' === $job ) {
					$todo = count( $this->ai->rows_to_name( Alg_WC_AEP_Shops::get_rows( $product, 'edit' ) ) );
					if ( 0 === $todo ) {
						++$res['left_out'];
						continue;
					}
					$res['rows'] += $todo;
				} elseif ( ! $product->is_type( 'external' ) ) {
					++$res['left_out'];
					continue;
				}
				$res['ids'][] = $id;
			}
			return $res;
		}

		/**
		 * Is a run going (running or paused).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array|null $run The run.
		 *
		 * @return bool
		 */
		public function is_active( $run ) {
			return ( is_array( $run ) && in_array( $run['status'], array( 'running', 'paused' ), true ) );
		}

		/**
		 * Start a run.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job Job: find-shops or name-shops.
		 * @param array  $ids Product IDs.
		 *
		 * @return array|WP_Error The run.
		 */
		public function start( $job, $ids ) {
			if ( ! isset( self::BULK[ $job ] ) ) {
				return new WP_Error( 'alg_wc_aep_ai_job', __( 'Unknown AI job.', 'external-products-currency-for-woocommerce' ), array( 'status' => 400 ) );
			}
			if ( ! function_exists( 'as_enqueue_async_action' ) ) {
				return new WP_Error( 'alg_wc_aep_ai_scheduler', __( 'Background jobs are not available on this site (WooCommerce\'s Action Scheduler is missing).', 'external-products-currency-for-woocommerce' ), array( 'status' => 500 ) );
			}
			if ( ! $this->ai->ready() ) {
				return $this->ai->not_connected();
			}
			if ( $this->is_active( $this->last_run() ) ) {
				return new WP_Error( 'alg_wc_aep_ai_busy', __( 'An AI run is already going. Stop it or wait until it is done, then start the next one.', 'external-products-currency-for-woocommerce' ), array( 'status' => 409 ) );
			}
			$eligible = $this->eligible( $job, $ids );
			if ( empty( $eligible['ids'] ) ) {
				return new WP_Error( 'alg_wc_aep_ai_none', $this->none_message( $job ), array( 'status' => 400 ) );
			}
			$run = array(
				'id'       => strtolower( wp_generate_password( 10, false ) ),
				'job'      => $job,
				'user'     => get_current_user_id(),
				'started'  => time(),
				'status'   => 'running',
				'pause'    => '',
				'needed'   => 0,
				'left'     => 0,
				'queue'    => $eligible['ids'],
				'order'    => array(),
				'items'    => array(),
				'credits'  => 0,
				'refunded' => 0,
				'estimate' => (int) $this->ai->estimate( $job, ( 'name-shops' === $job ? $eligible['rows'] : count( $eligible['ids'] ) ) )['credits'],
			);
			foreach ( $eligible['ids'] as $id ) {
				$run['items'][ $id ] = $this->new_item( $id );
			}
			$this->save_run( $run );
			update_option( self::LAST_RUN, $run['id'], false );
			$this->enqueue( $run['id'] );
			return $run;
		}

		/**
		 * Get a new result item for a product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param int $id Product ID.
		 *
		 * @return array
		 */
		public function new_item( $id ) {
			return array(
				'name'     => wp_specialchars_decode( (string) get_the_title( $id ), ENT_QUOTES ),
				'modified' => $this->modified( $id ),
				'state'    => 'waiting',
				'shops'    => array(),
				'names'    => array(),
				'credits'  => 0,
				'searches' => 0,
				'refunded' => 0,
				'message'  => '',
				'applied'  => false,
				'done'     => 0,
			);
		}

		/**
		 * Get the message for a selection without any product the job can work on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job Job.
		 *
		 * @return string
		 */
		public function none_message( $job ) {
			return ( 'name-shops' === $job ?
				__( 'Every shop on the selected products already has a name and a button text.', 'external-products-currency-for-woocommerce' ) :
				__( 'None of the selected products is an External/Affiliate product.', 'external-products-currency-for-woocommerce' ) );
		}

		/**
		 * Queue the next job of a run (unless one is waiting already).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id Run ID.
		 */
		public function enqueue( $id ) {
			if ( ! function_exists( 'as_enqueue_async_action' ) ) {
				return;
			}
			$pending = as_get_scheduled_actions(
				array(
					'hook'     => self::HOOK,
					'args'     => array( $id ),
					'group'    => self::GROUP,
					'status'   => ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 1,
				),
				'ids'
			);
			if ( empty( $pending ) ) {
				as_enqueue_async_action( self::HOOK, array( $id ), self::GROUP );
			}
		}

		/**
		 * Run one job: the next product (Find shops) or the next products up to 30 shop rows (Name shops).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id Run ID.
		 */
		public function run_job( $id ) {
			$run = $this->get_run( $id );
			if ( ! $run || 'running' !== $run['status'] ) {
				return;
			}
			if ( empty( $run['queue'] ) ) {
				$this->update_run( $id, array( $this, 'finish' ) );
				return;
			}
			if ( $run['user'] && ! get_current_user_id() ) {
				// Edit rights and the AI Credits capability are checked as the merchant who started the run.
				wp_set_current_user( (int) $run['user'] );
			}
			if ( 'name-shops' === $run['job'] ) {
				$this->job_names( $run );
			} else {
				$this->job_find( $run, (int) reset( $run['queue'] ) );
			}
			$run = $this->get_run( $id );
			if ( $run && 'running' === $run['status'] ) {
				if ( empty( $run['queue'] ) ) {
					$this->update_run( $id, array( $this, 'finish' ) );
				} else {
					$this->enqueue( $id );
				}
			}
		}

		/**
		 * Mark a run done when nothing waits.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 *
		 * @return array
		 */
		public function finish( $run ) {
			if ( empty( $run['queue'] ) && 'running' === $run['status'] ) {
				$run['status'] = 'done';
			}
			return $run;
		}

		/**
		 * Check a product before its job: it must still exist and must not have changed since the run started.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 * @param int   $pid Product ID.
		 *
		 * @return WC_Product|string The product, or the item state: gone or skipped.
		 */
		public function check_product( $run, $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product || 'trash' === $product->get_status() ) {
				return 'gone';
			}
			if ( $this->modified( $pid ) > (int) $run['items'][ $pid ]['modified'] ) {
				return 'skipped';
			}
			return $product;
		}

		/**
		 * Set an item's result and take it off the queue.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id     Run ID.
		 * @param int    $pid    Product ID.
		 * @param array  $result Item fields.
		 */
		public function set_item( $id, $pid, $result ) {
			$this->update_run(
				$id,
				function ( $run ) use ( $pid, $result ) {
					if ( ! isset( $run['items'][ $pid ] ) ) {
						return $run;
					}
					$run['items'][ $pid ] = array_merge( $run['items'][ $pid ], $result, array( 'done' => time() ) );
					$run['queue']         = array_values( array_diff( $run['queue'], array( $pid ) ) );
					$run['order']         = array_values( array_diff( $run['order'], array( $pid ) ) );
					$run['order'][]       = $pid;
					$run['credits']      += (int) ( isset( $result['credits'] ) ? $result['credits'] : 0 );
					$run['refunded']     += (int) ( isset( $result['refunded'] ) ? $result['refunded'] : 0 );
					return $run;
				}
			);
		}

		/**
		 * Pause a run: not enough credits, or the site is not connected. The product waits at the front.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string   $id    Run ID.
		 * @param array    $pids  Product IDs that wait.
		 * @param WP_Error $error Error.
		 */
		public function pause( $id, $pids, $error ) {
			$data = (array) $error->get_error_data();
			$this->update_run(
				$id,
				function ( $run ) use ( $pids, $error, $data ) {
					foreach ( $pids as $pid ) {
						if ( isset( $run['items'][ $pid ] ) ) {
							$run['items'][ $pid ]['state'] = 'waiting';
						}
					}
					if ( 'running' === $run['status'] ) {
						$run['status'] = 'paused';
					}
					$run['pause']  = ( 'alg_wc_aep_ai_low_credits' === $error->get_error_code() ? 'credits' : 'connect' );
					$run['needed'] = (int) ( isset( $data['needed'] ) ? $data['needed'] : 0 );
					$run['left']   = (int) ( isset( $data['left'] ) ? $data['left'] : 0 );
					return $run;
				}
			);
		}

		/**
		 * Mark products as being worked on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id   Run ID.
		 * @param array  $pids Product IDs.
		 */
		public function mark_busy( $id, $pids ) {
			$this->update_run(
				$id,
				function ( $run ) use ( $pids ) {
					foreach ( $pids as $pid ) {
						if ( isset( $run['items'][ $pid ] ) ) {
							$run['items'][ $pid ]['state'] = 'busy';
						}
					}
					return $run;
				}
			);
		}

		/**
		 * Find shops job: one product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 * @param int   $pid Product ID.
		 */
		public function job_find( $run, $pid ) {
			$product = $this->check_product( $run, $pid );
			if ( ! is_object( $product ) ) {
				$this->set_item( $run['id'], $pid, array( 'state' => $product ) );
				return;
			}
			$this->mark_busy( $run['id'], array( $pid ) );
			$res = $this->ai->find_shops( $product );
			if ( is_wp_error( $res ) ) {
				if ( in_array( $res->get_error_code(), array( 'alg_wc_aep_ai_low_credits', 'alg_wc_aep_ai_not_connected' ), true ) ) {
					$this->pause( $run['id'], array( $pid ), $res );
					return;
				}
				$data = (array) $res->get_error_data();
				$this->set_item(
					$run['id'],
					$pid,
					array(
						'state'    => 'failed',
						'message'  => $res->get_error_message(),
						'credits'  => (int) ( isset( $data['charged'] ) ? $data['charged'] : 0 ),
						'refunded' => (int) ( isset( $data['refunded'] ) ? $data['refunded'] : 0 ),
					)
				);
				return;
			}
			$this->set_item(
				$run['id'],
				$pid,
				array(
					'state'    => ( empty( $res['shops'] ) ? 'none' : 'found' ),
					'shops'    => $res['shops'],
					'credits'  => (int) $res['credits'],
					'searches' => (int) $res['searches'],
					'refunded' => 0,
					'message'  => '',
				)
			);
		}

		/**
		 * Name shops job: the next products, up to 30 shop rows in one call.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 */
		public function job_names( $run ) {
			$rows  = array();
			$map   = array();
			$batch = array();
			foreach ( $run['queue'] as $pid ) {
				$pid     = (int) $pid;
				$product = $this->check_product( $run, $pid );
				if ( ! is_object( $product ) ) {
					$this->set_item( $run['id'], $pid, array( 'state' => $product ) );
					continue;
				}
				$todo = $this->ai->rows_to_name( Alg_WC_AEP_Shops::get_rows( $product, 'edit' ) );
				if ( ! empty( $batch ) && count( $rows ) + count( $todo ) > Alg_WC_AEP_AI::NAME_BATCH ) {
					break;
				}
				$batch[] = $pid;
				foreach ( $todo as $index => $row ) {
					if ( count( $rows ) >= Alg_WC_AEP_AI::NAME_BATCH ) {
						break;
					}
					$global          = count( $rows );
					$row['index']    = $global;
					$rows[]          = $row;
					$map[ $global ] = array( $pid, $index );
				}
				if ( count( $rows ) >= Alg_WC_AEP_AI::NAME_BATCH ) {
					break;
				}
			}
			if ( empty( $batch ) ) {
				return;
			}
			if ( empty( $rows ) ) {
				foreach ( $batch as $pid ) {
					$this->set_item( $run['id'], $pid, array( 'state' => 'none' ) );
				}
				return;
			}
			$this->mark_busy( $run['id'], $batch );
			$res = $this->ai->name_shops( $rows );
			if ( is_wp_error( $res ) && in_array( $res->get_error_code(), array( 'alg_wc_aep_ai_low_credits', 'alg_wc_aep_ai_not_connected' ), true ) ) {
				$this->pause( $run['id'], $batch, $res );
				return;
			}
			$per = array();
			if ( ! is_wp_error( $res ) ) {
				foreach ( $res['names'] as $global => $name ) {
					if ( isset( $map[ $global ] ) ) {
						$per[ $map[ $global ][0] ][ $map[ $global ][1] ] = $name;
					}
				}
			}
			$data = ( is_wp_error( $res ) ? (array) $res->get_error_data() : array() );
			foreach ( $batch as $i => $pid ) {
				if ( is_wp_error( $res ) ) {
					$result = array(
						'state'    => 'failed',
						'message'  => $res->get_error_message(),
						'credits'  => ( 0 === $i ? (int) ( isset( $data['charged'] ) ? $data['charged'] : 0 ) : 0 ),
						'refunded' => ( 0 === $i ? (int) ( isset( $data['refunded'] ) ? $data['refunded'] : 0 ) : 0 ),
					);
				} else {
					$result = array(
						'state'   => ( empty( $per[ $pid ] ) ? 'none' : 'named' ),
						'names'   => ( isset( $per[ $pid ] ) ? $per[ $pid ] : array() ),
						'credits' => ( 0 === $i ? (int) $res['credits'] : 0 ),
						'message' => '',
					);
				}
				$this->set_item( $run['id'], $pid, $result );
			}
		}

		/**
		 * Stop a run after the product being worked on: waiting jobs are taken off the queue.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id Run ID.
		 *
		 * @return array|null
		 */
		public function stop( $id ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::HOOK, array( $id ), self::GROUP );
			}
			return $this->update_run(
				$id,
				function ( $run ) {
					if ( in_array( $run['status'], array( 'running', 'paused' ), true ) ) {
						$run['status'] = 'stopped';
					}
					return $run;
				}
			);
		}

		/**
		 * Continue a paused or stopped run.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id Run ID.
		 *
		 * @return array|WP_Error|null
		 */
		public function resume( $id ) {
			if ( ! $this->ai->ready() ) {
				return $this->ai->not_connected();
			}
			$run = $this->update_run(
				$id,
				function ( $run ) {
					if ( ! empty( $run['queue'] ) ) {
						$run['status'] = 'running';
						$run['pause']  = '';
					}
					return $run;
				}
			);
			if ( $run && 'running' === $run['status'] ) {
				$this->enqueue( $id );
			}
			return $run;
		}

		/**
		 * Search a product again: a failed one (Retry) or a skipped one (Search again).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id  Run ID.
		 * @param int    $pid Product ID.
		 *
		 * @return array|WP_Error|null
		 */
		public function retry( $id, $pid ) {
			if ( ! $this->ai->ready() ) {
				return $this->ai->not_connected();
			}
			$modified = $this->modified( $pid );
			$run      = $this->update_run(
				$id,
				function ( $run ) use ( $pid, $modified ) {
					if ( ! isset( $run['items'][ $pid ] ) || ! in_array( $run['items'][ $pid ]['state'], array( 'failed', 'skipped', 'none' ), true ) ) {
						return $run;
					}
					$run['items'][ $pid ] = array_merge(
						$run['items'][ $pid ],
						array(
							'state'    => 'waiting',
							'modified' => $modified,
							'message'  => '',
							'shops'    => array(),
							'names'    => array(),
						)
					);
					$run['order']         = array_values( array_diff( $run['order'], array( $pid ) ) );
					if ( ! in_array( $pid, $run['queue'], true ) ) {
						array_unshift( $run['queue'], $pid );
					}
					$run['status'] = 'running';
					$run['pause']  = '';
					return $run;
				}
			);
			if ( $run && 'running' === $run['status'] ) {
				$this->enqueue( $id );
			}
			return $run;
		}

		/**
		 * Add the names a run found to a product: only to empty fields of rows that still have the same link.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id  Run ID.
		 * @param int    $pid Product ID, or 0 for every product of the run.
		 *
		 * @return int Fields filled.
		 */
		public function apply_names( $id, $pid ) {
			$run = $this->get_run( $id );
			if ( ! $run || 'name-shops' !== $run['job'] ) {
				return 0;
			}
			$filled = 0;
			$done   = array();
			foreach ( $run['items'] as $item_id => $item ) {
				if ( ( $pid && (int) $item_id !== (int) $pid ) || 'named' !== $item['state'] || ! empty( $item['applied'] ) || ! current_user_can( 'edit_post', $item_id ) ) {
					continue;
				}
				$product = wc_get_product( $item_id );
				if ( ! $product ) {
					continue;
				}
				$rows    = Alg_WC_AEP_Shops::get_rows( $product, 'edit' );
				$changed = 0;
				foreach ( $item['names'] as $index => $name ) {
					if ( ! isset( $rows[ $index ] ) || $rows[ $index ]['url'] !== $name['url'] ) {
						continue;
					}
					foreach ( array( 'shop', 'button_text' ) as $key ) {
						if ( isset( $name[ $key ] ) && '' === $rows[ $index ][ $key ] && '' !== $name[ $key ] ) {
							$rows[ $index ][ $key ] = $name[ $key ];
							++$changed;
						}
					}
				}
				if ( $changed ) {
					Alg_WC_AEP_Shops::set_rows( $product, $rows );
					$product->save();
				}
				$filled          += $changed;
				$done[ $item_id ] = true;
			}
			$this->update_run(
				$id,
				function ( $run ) use ( $done ) {
					foreach ( array_keys( $done ) as $item_id ) {
						$run['items'][ $item_id ]['applied'] = true;
					}
					return $run;
				}
			);
			return $filled;
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Products list: bulk actions and the cost check.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Can the current user start runs here.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function can_run() {
			return ( current_user_can( self::CAP ) && $this->ai->is_available() );
		}

		/**
		 * Add the bulk actions.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $actions Bulk actions.
		 *
		 * @return array
		 */
		public function add_bulk_actions( $actions ) {
			if ( $this->can_run() ) {
				$actions[ self::BULK['find-shops'] ] = __( 'Find shops with AI', 'external-products-currency-for-woocommerce' );
				$actions[ self::BULK['name-shops'] ] = __( 'Name shops with AI', 'external-products-currency-for-woocommerce' );
			}
			return $actions;
		}

		/**
		 * Get the key of the user's pending selection.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function selection_key() {
			return 'alg_wc_aep_ai_selection_' . get_current_user_id();
		}

		/**
		 * Handle a bulk action: keep the selection and show the cost check above the list (nothing runs yet).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $redirect Redirect URL.
		 * @param string $action   Action.
		 * @param array  $ids      Product IDs.
		 *
		 * @return string
		 */
		public function handle_bulk_action( $redirect, $action, $ids ) {
			$job = array_search( $action, self::BULK, true );
			if ( false === $job || ! $this->can_run() ) {
				return $redirect;
			}
			set_transient(
				$this->selection_key(),
				array(
					'job' => $job,
					'ids' => array_values( array_map( 'absint', (array) $ids ) ),
				),
				HOUR_IN_SECONDS
			);
			return add_query_arg( 'alg_wc_aep_ai_confirm', $job, remove_query_arg( 'alg_wc_aep_ai_confirm', $redirect ) );
		}

		/**
		 * Get the job of the cost check on the Products list ('' when none).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function confirm_job() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only: picks which box the screen shows.
			$job = ( isset( $_GET['alg_wc_aep_ai_confirm'] ) ? sanitize_key( wp_unslash( $_GET['alg_wc_aep_ai_confirm'] ) ) : '' );
			return ( isset( self::BULK[ $job ] ) ? $job : '' );
		}

		/**
		 * Render the cost check above the Products list: how many products, the cost, the credits left, Run and Cancel.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_confirm() {
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			$job    = $this->confirm_job();
			if ( ! $screen || 'edit-product' !== $screen->id || '' === $job || ! $this->can_run() ) {
				return;
			}
			$selection = get_transient( $this->selection_key() );
			if ( ! is_array( $selection ) || $job !== $selection['job'] ) {
				return;
			}
			$eligible = $this->eligible( $job, $selection['ids'] );
			$count    = count( $eligible['ids'] );
			$amount   = ( 'name-shops' === $job ? $eligible['rows'] : $count );
			$estimate = (int) $this->ai->estimate( $job, $amount )['credits'];
			$cancel   = remove_query_arg( array( 'alg_wc_aep_ai_confirm' ) );
			echo '<div class="notice alg-wc-aep-ui alg-wc-aep-ai-confirm" data-alg-wc-aep-ai-confirm><section class="card">';
			if ( 0 === $count ) {
				echo '<div class="card-body"><p>' . esc_html( $this->none_message( $job ) ) . '</p></div>';
				echo '<div class="card-foot"><span></span><a class="btn btn-secondary btn-sm" href="' . esc_url( $cancel ) . '">' . esc_html__( 'Close', 'external-products-currency-for-woocommerce' ) . '</a></div></section></div>';
				return;
			}
			echo '<div class="card-head"><h2 class="card-title">' . esc_html( $this->confirm_title( $job, $count, $eligible['rows'] ) ) . '</h2></div>';
			echo '<div class="card-body small">';
			echo '<p>' . esc_html( $this->confirm_text( $job ) ) . '</p>';
			if ( $eligible['left_out'] > 0 ) {
				echo '<p class="muted">' . esc_html(
					sprintf(
						( 'name-shops' === $job ?
							/* translators: %s: Number of products. */
							_n( '%s selected product has no shop without a name and was left out.', '%s selected products have no shop without a name and were left out.', $eligible['left_out'], 'external-products-currency-for-woocommerce' ) :
							/* translators: %s: Number of products. */
							_n( '%s selected product is not an External/Affiliate product and was left out.', '%s selected products are not External/Affiliate products and were left out.', $eligible['left_out'], 'external-products-currency-for-woocommerce' ) ),
						number_format_i18n( $eligible['left_out'] )
					)
				) . '</p>';
			}
			$balance = ( $this->ai->uses_credits() ? $this->ai->balance() : null );
			if ( null !== $balance ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: Number of credits. */
						_n( 'You have %s credit.', 'You have %s credits.', $balance, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $balance )
					)
				);
				if ( $balance < $estimate ) {
					echo ' <span class="chip chip-warn">' . esc_html(
						sprintf(
							/* translators: %s: Number of products. */
							_n( 'Not enough credits for %s product: buy credits or pick fewer.', 'Not enough credits for %s products: buy credits or pick fewer.', $count, 'external-products-currency-for-woocommerce' ),
							number_format_i18n( $count )
						)
					) . '</span>';
					if ( $this->ai->can_connect() ) {
						echo ' <a href="' . esc_url( $this->ai->buy_url() ) . '">' . esc_html__( 'Buy credits', 'external-products-currency-for-woocommerce' ) . '</a>';
					}
				}
				echo '</p>';
			}
			echo '</div>';
			if ( ! $this->ai->ready() ) {
				$error = $this->ai->not_connected();
				$data  = (array) $error->get_error_data();
				echo '<div class="card-foot"><p class="small">' . esc_html( $error->get_error_message() ) . '</p><div class="actions">' .
					'<a class="btn btn-text btn-sm" href="' . esc_url( $cancel ) . '">' . esc_html__( 'Cancel', 'external-products-currency-for-woocommerce' ) . '</a>' .
					( ! empty( $data['link'] ) ? '<a class="btn btn-primary btn-sm" href="' . esc_url( $data['link'] ) . '">' . esc_html( $data['label'] ) . '</a>' : '' ) .
					'</div></div></section></div>';
				return;
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="card-foot"><span></span><div class="actions">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			echo '<input type="hidden" name="do" value="start" />';
			echo '<input type="hidden" name="job" value="' . esc_attr( $job ) . '" />';
			wp_nonce_field( self::ACTION, '_alg_wc_aep_ai_nonce' );
			echo '<a class="btn btn-text btn-sm" href="' . esc_url( $cancel ) . '">' . esc_html__( 'Cancel', 'external-products-currency-for-woocommerce' ) . '</a>';
			echo '<button type="submit" class="btn btn-primary btn-sm alg-wc-aep-ai-btn" data-alg-wc-aep-ai-run>' . esc_html__( 'Run', 'external-products-currency-for-woocommerce' ) . '</button>';
			echo '</div></form></section></div>';
		}

		/**
		 * Get the title of the cost check: "Find shops for 3 products: about 90 credits".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job   Job.
		 * @param int    $count Products.
		 * @param int    $rows  Rows to name.
		 *
		 * @return string
		 */
		public function confirm_title( $job, $count, $rows ) {
			$cost = $this->ai->cost_text( $job, ( 'name-shops' === $job ? $rows : $count ) );
			if ( 'name-shops' === $job ) {
				$title = sprintf(
					/* translators: 1: Shops, e.g. "5 shops". 2: Products, e.g. "3 products". */
					__( 'Name %1$s on %2$s', 'external-products-currency-for-woocommerce' ),
					sprintf(
						/* translators: %s: Number of shops. */
						_n( '%s shop', '%s shops', $rows, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $rows )
					),
					sprintf(
						/* translators: %s: Number of products. */
						_n( '%s product', '%s products', $count, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $count )
					)
				);
			} else {
				$title = sprintf(
					/* translators: %s: Number of products. */
					_n( 'Find shops for %s product', 'Find shops for %s products', $count, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $count )
				);
			}
			return ( '' !== $cost ? sprintf(
				/* translators: 1: What the job does, e.g. "Find shops for 3 products". 2: Cost, e.g. "about 90 credits". */
				__( '%1$s: %2$s', 'external-products-currency-for-woocommerce' ),
				$title,
				$cost
			) : $title );
		}

		/**
		 * Get the explanation of the cost check.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job Job.
		 *
		 * @return string
		 */
		public function confirm_text( $job ) {
			if ( 'name-shops' === $job ) {
				$text = __( 'AI writes a shop name and a button text for each shop that has neither, from its link, in your store language. It runs in the background; names are added only when you click Add names.', 'external-products-currency-for-woocommerce' );
			} else {
				$text = __( 'AI searches the web for shops that sell each exact product, shops in your store\'s country first. It runs in the background, one product at a time; nothing is added until you review each product. Your tracking tags are never sent.', 'external-products-currency-for-woocommerce' );
			}
			if ( $this->ai->uses_credits() ) {
				$text .= ' ' . ( 'name-shops' === $job ?
					__( 'About 1 credit for up to 30 shops, 1 credit is 1 US cent.', 'external-products-currency-for-woocommerce' ) :
					__( '25 to 35 credits a product, 1 credit is 1 US cent.', 'external-products-currency-for-woocommerce' ) );
			}
			return $text;
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Run screen.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Add the run screen under Products.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function add_page() {
			add_submenu_page(
				'edit.php?post_type=product',
				__( 'Find shops with AI', 'external-products-currency-for-woocommerce' ),
				__( 'Find shops with AI', 'external-products-currency-for-woocommerce' ),
				self::CAP,
				self::PAGE,
				array( $this, 'render_page' )
			);
		}

		/**
		 * Keep the run screen out of the menu unless a run was started in the last 7 days (it stays reachable).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function hide_page() {
			if ( ! $this->last_run() ) {
				remove_submenu_page( 'edit.php?post_type=product', self::PAGE );
			}
		}

		/**
		 * Give the run screen its title when it is not in the menu.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $admin_title Admin title.
		 * @param string $title       Page title.
		 *
		 * @return string
		 */
		public function admin_title( $admin_title, $title ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen check only.
			if ( '' === trim( (string) $title ) && isset( $_GET['page'] ) && self::PAGE === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
				return __( 'Find shops with AI', 'external-products-currency-for-woocommerce' ) . $admin_title;
			}
			return $admin_title;
		}

		/**
		 * Get the run screen URL.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $args Query arguments.
		 *
		 * @return string
		 */
		public function page_url( $args = array() ) {
			return add_query_arg(
				array_merge(
					array(
						'post_type' => 'product',
						'page'      => self::PAGE,
					),
					$args
				),
				admin_url( 'edit.php' )
			);
		}

		/**
		 * Render the run screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_page() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to run AI jobs.', 'external-products-currency-for-woocommerce' ), '', array( 'response' => 403 ) );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only: picks the run shown.
			$id  = ( isset( $_GET['run'] ) ? sanitize_key( wp_unslash( $_GET['run'] ) ) : '' );
			$run = ( '' !== $id ? $this->get_run( $id ) : $this->last_run() );
			Alg_WC_AEP_Admin_UI::open(
				'ai-run',
				array(
					'eyebrow' => __( 'AI', 'external-products-currency-for-woocommerce' ),
					'title'   => ( $run && 'name-shops' === $run['job'] ? __( 'Name shops with AI', 'external-products-currency-for-woocommerce' ) : __( 'Find shops with AI', 'external-products-currency-for-woocommerce' ) ),
					'lead'    => __( 'AI looks for other shops that sell your affiliate products. You review every shop before it is added.', 'external-products-currency-for-woocommerce' ),
				)
			);
			$this->render_flash();
			if ( ! $run ) {
				echo '<section class="card"><div class="empty">' . Alg_WC_AEP_Admin_UI::brand_mark( 64 ) . // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in brand_mark().
					'<h2>' . esc_html__( 'No AI run yet', 'external-products-currency-for-woocommerce' ) . '</h2>' .
					'<p>' . esc_html__( 'On Products, tick the affiliate products, then choose "Find shops with AI" or "Name shops with AI" in Bulk actions.', 'external-products-currency-for-woocommerce' ) . '</p>' .
					'<div class="actions"><a class="btn btn-primary" href="' . esc_url( admin_url( 'edit.php?post_type=product&alg_wc_aep_shops=one' ) ) . '">' . esc_html__( 'Affiliate products with one shop', 'external-products-currency-for-woocommerce' ) . '</a></div>' .
					'</div></section>';
				Alg_WC_AEP_Admin_UI::close();
				return;
			}
			$rest = array(
				'url'   => esc_url_raw( rest_url( Alg_WC_AEP_AI::NS . '/ai/runs/' . $run['id'] ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'stopAsk' => __( 'Stop after the product being searched? Products already done keep their results.', 'external-products-currency-for-woocommerce' ),
					'error'   => __( 'Something went wrong. Reload the page and try again.', 'external-products-currency-for-woocommerce' ),
				),
			);
			echo '<div class="alg-wc-aep-ai-run" data-alg-wc-aep-ai-run="' . esc_attr( wp_json_encode( $rest ) ) . '" aria-live="polite">';
			echo $this->render_run( $run ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render_run().
			echo '</div>';
			echo '<noscript><p><a class="btn btn-secondary btn-sm" href="' . esc_url( $this->page_url( array( 'run' => $run['id'] ) ) ) . '">' . esc_html__( 'Refresh', 'external-products-currency-for-woocommerce' ) . '</a></p></noscript>';
			Alg_WC_AEP_Admin_UI::close();
		}

		/**
		 * Render the message after a form on the run screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_flash() {
			$key   = 'alg_wc_aep_ai_flash_' . get_current_user_id();
			$flash = get_transient( $key );
			if ( is_array( $flash ) && ! empty( $flash['message'] ) ) {
				delete_transient( $key );
				echo '<div class="notice notice-' . ( 'error' === $flash['type'] ? 'error' : 'success' ) . ' alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html( $flash['message'] ) . '</p></div>';
			}
		}

		/**
		 * Get the number of finished items.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 *
		 * @return int
		 */
		public function done_count( $run ) {
			$done = 0;
			foreach ( $run['items'] as $item ) {
				if ( ! in_array( $item['state'], array( 'waiting', 'busy' ), true ) ) {
					++$done;
				}
			}
			return $done;
		}

		/**
		 * Get a form button of the run screen (works without JavaScript; the script sends it through REST).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $run     The run.
		 * @param string $do      stop, continue, retry or apply.
		 * @param string $label   Button text.
		 * @param int    $product Product ID.
		 * @param string $class   Button classes.
		 *
		 * @return string
		 */
		public function form_button( $run, $do, $label, $product = 0, $class = 'btn btn-secondary btn-sm' ) {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="alg-wc-aep-ai-run-form" data-do="' . esc_attr( $do ) . '" data-product="' . esc_attr( (int) $product ) . '">' .
				'<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />' .
				'<input type="hidden" name="do" value="' . esc_attr( $do ) . '" />' .
				'<input type="hidden" name="run" value="' . esc_attr( $run['id'] ) . '" />' .
				'<input type="hidden" name="product" value="' . esc_attr( (int) $product ) . '" />' .
				wp_nonce_field( self::ACTION, '_alg_wc_aep_ai_nonce', false, false ) .
				'<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
		}

		/**
		 * Render a run: progress, totals, state and the result list (also sent to the script while the run goes).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 *
		 * @return string HTML.
		 */
		public function render_run( $run ) {
			$total   = count( $run['items'] );
			$done    = $this->done_count( $run );
			$names   = ( 'name-shops' === $run['job'] );
			$found   = 0;
			$on      = 0;
			$named   = 0;
			$waiting = count( $run['queue'] );
			foreach ( $run['items'] as $item ) {
				if ( 'found' === $item['state'] ) {
					$found += count( $item['shops'] );
					++$on;
				} elseif ( 'named' === $item['state'] ) {
					$named += count( $item['names'] );
					++$on;
				}
			}
			$html = '<div class="alg-wc-aep-ai-run-body" data-status="' . esc_attr( $run['status'] ) . '">';

			// Head: what runs, since when, and its state.
			$states = array(
				'running' => array( 'chip-info', __( 'Running', 'external-products-currency-for-woocommerce' ) ),
				'paused'  => array( 'chip-warn', __( 'Paused', 'external-products-currency-for-woocommerce' ) ),
				'done'    => array( 'chip-ok', __( 'Done', 'external-products-currency-for-woocommerce' ) ),
				'stopped' => array( '', __( 'Stopped', 'external-products-currency-for-woocommerce' ) ),
			);
			$state  = ( isset( $states[ $run['status'] ] ) ? $states[ $run['status'] ] : $states['running'] );
			$html  .= '<section class="card"><div class="card-head"><div>';
			$html  .= '<h2 class="card-title alg-wc-aep-ai-run-title">' . esc_html(
				$names ?
				sprintf(
					/* translators: %s: Number of products. */
					_n( 'Naming shops on %s product', 'Naming shops on %s products', $total, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $total )
				) :
				sprintf(
					/* translators: %s: Number of products. */
					_n( 'Finding shops for %s product', 'Finding shops for %s products', $total, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $total )
				)
			) . '</h2>';
			$html  .= '<p class="card-sub">' . esc_html(
				sprintf(
					/* translators: %s: Date and time. */
					__( 'Started %s.', 'external-products-currency-for-woocommerce' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $run['started'] )
				) . ' ' . ( $names ?
					__( 'It runs in the background, so you can leave this page. Names are added only when you click Add names.', 'external-products-currency-for-woocommerce' ) :
					__( 'It runs in the background, so you can leave this page. Nothing is added to a product until you review it.', 'external-products-currency-for-woocommerce' ) )
			) . '</p>';
			$html  .= '</div><span class="chip ' . esc_attr( $state[0] ) . '">' . esc_html( $state[1] ) . '</span></div>';
			$html  .= '<div class="card-body stack">';

			// State.
			if ( 'paused' === $run['status'] ) {
				if ( 'credits' === $run['pause'] ) {
					$text = sprintf(
						/* translators: 1: Number of products. 2: Credits needed. 3: Credits left. */
						_n( 'Paused: not enough credits. %1$s product waits and needs about %2$s credits; %3$s are left. Buy credits, then continue, or stop here. Results so far stay ready to review.', 'Paused: not enough credits. %1$s products wait and need about %2$s credits; %3$s are left. Buy credits, then continue, or stop here. Results so far stay ready to review.', $waiting, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $waiting ),
						number_format_i18n( (int) $this->ai->estimate( $run['job'], $waiting )['credits'] ),
						number_format_i18n( (int) $run['left'] )
					);
				} else {
					$text = __( 'Paused: this site is not connected to WPFactory AI. Turn on AI, then continue.', 'external-products-currency-for-woocommerce' );
				}
				$html .= '<div class="banner banner-warn"><p>' . esc_html( $text ) . '</p><div class="actions alg-wc-aep-ai-actions">';
				$html .= $this->form_button( $run, 'stop', __( 'Stop', 'external-products-currency-for-woocommerce' ), 0, 'btn btn-text btn-sm' );
				if ( $this->ai->can_connect() ) {
					$html .= '<a class="btn btn-secondary btn-sm" href="' . esc_url( 'credits' === $run['pause'] ? $this->ai->buy_url() : $this->ai->screen_url() ) . '">' . esc_html( 'credits' === $run['pause'] ? __( 'Buy credits', 'external-products-currency-for-woocommerce' ) : __( 'Turn on AI', 'external-products-currency-for-woocommerce' ) ) . '</a>';
				}
				$html .= $this->form_button( $run, 'continue', __( 'Continue', 'external-products-currency-for-woocommerce' ), 0, 'btn btn-primary btn-sm' ) . '</div></div>';
			} elseif ( 'done' === $run['status'] ) {
				$html .= '<div class="banner banner-ok"><p>' . esc_html( $this->done_text( $run, $found, $named, $on ) ) . '</p>' .
					( $names && $named > 0 && $this->has_unapplied( $run ) ? '<div class="actions alg-wc-aep-ai-actions">' . $this->form_button( $run, 'apply', __( 'Add all names', 'external-products-currency-for-woocommerce' ), 0, 'btn btn-primary btn-sm' ) . '</div>' : '' ) . '</div>';
			} elseif ( 'stopped' === $run['status'] ) {
				$html .= '<div class="banner banner-info"><p>' . esc_html(
					sprintf(
						/* translators: 1: Number of products done. 2: Number of products. */
						_n( 'Stopped. %1$s of %2$s product was done. The rest were not charged.', 'Stopped. %1$s of %2$s products were done. The rest were not charged.', $total, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $done ),
						number_format_i18n( $total )
					)
				) . '</p>' . ( $waiting > 0 ? '<div class="actions alg-wc-aep-ai-actions">' . $this->form_button(
					$run,
					'continue',
					sprintf(
						/* translators: %s: Number of products. */
						_n( 'Continue with the other %s product', 'Continue with the other %s products', $waiting, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $waiting )
					)
				) . '</div>' : '' ) . '</div>';
			}

			// Progress.
			$html .= '<div class="alg-wc-aep-ai-progress-line"><b>' . esc_html(
				sprintf(
					/* translators: 1: Number of products done. 2: Number of products. */
					_n( '%1$s of %2$s product done', '%1$s of %2$s products done', $total, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $done ),
					number_format_i18n( $total )
				)
			) . '</b>' . ( in_array( $run['status'], array( 'paused', 'done', 'stopped' ), true ) ? '' : $this->form_button( $run, 'stop', __( 'Stop', 'external-products-currency-for-woocommerce' ) ) ) . '</div>';
			$html .= '<progress class="alg-wc-aep-ai-progress" max="' . esc_attr( max( 1, $total ) ) . '" value="' . esc_attr( $done ) . '"></progress>';

			// Totals.
			$tiles = array();
			$on_products = sprintf(
				/* translators: %s: Number of products. */
				_n( 'on %s product', 'on %s products', $on, 'external-products-currency-for-woocommerce' ),
				number_format_i18n( $on )
			);
			if ( $names ) {
				$tiles[] = array( __( 'Shops named', 'external-products-currency-for-woocommerce' ), number_format_i18n( $named ), $on_products );
			} else {
				$tiles[] = array( __( 'Shops found', 'external-products-currency-for-woocommerce' ), number_format_i18n( $found ), $on_products );
			}
			if ( $this->ai->uses_credits() ) {
				$tiles[] = array( __( 'Credits used', 'external-products-currency-for-woocommerce' ), number_format_i18n( max( 0, (int) $run['credits'] - (int) $run['refunded'] ) ), '' );
				$tiles[] = array( __( 'Estimated credits', 'external-products-currency-for-woocommerce' ), number_format_i18n( (int) $run['estimate'] ), '' );
				$left = $this->ai->cached_balance();
				if ( null !== $left ) {
					$tiles[] = array( __( 'Credits left', 'external-products-currency-for-woocommerce' ), number_format_i18n( $left ), '' );
				}
			}
			$html .= '<div class="tiles alg-wc-aep-ai-totals">';
			foreach ( $tiles as $tile ) {
				$html .= '<div class="tile"><span class="eyebrow">' . esc_html( $tile[0] ) . '</span><b>' . esc_html( $tile[1] ) . '</b>' . ( '' !== $tile[2] ? '<span class="hint">' . esc_html( $tile[2] ) . '</span>' : '' ) . '</div>';
			}
			$html .= '</div></div></section>';

			// Results: newest first, then the products that wait.
			$html .= '<section class="card"><div class="card-head"><h2 class="card-title">' . esc_html__( 'Results', 'external-products-currency-for-woocommerce' ) . '</h2></div>';
			$html .= '<div class="alg-wc-aep-ai-results" role="list">';
			$ids   = array_reverse( $run['order'] );
			foreach ( $run['items'] as $pid => $item ) {
				if ( 'busy' === $item['state'] ) {
					array_unshift( $ids, $pid );
				}
			}
			foreach ( $run['queue'] as $pid ) {
				if ( ! in_array( (int) $pid, array_map( 'intval', $ids ), true ) ) {
					$ids[] = (int) $pid;
				}
			}
			foreach ( array_unique( array_map( 'intval', $ids ) ) as $pid ) {
				if ( isset( $run['items'][ $pid ] ) ) {
					$html .= $this->render_item( $run, $pid, $run['items'][ $pid ] );
				}
			}
			$html .= '</div></section></div>';
			return $html;
		}

		/**
		 * Has a Name shops run names that were not added yet.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run The run.
		 *
		 * @return bool
		 */
		public function has_unapplied( $run ) {
			foreach ( $run['items'] as $item ) {
				if ( 'named' === $item['state'] && empty( $item['applied'] ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Get the "Done." line.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run   The run.
		 * @param int   $found Shops found.
		 * @param int   $named Shops named.
		 * @param int   $on    Products with results.
		 *
		 * @return string
		 */
		public function done_text( $run, $found, $named, $on ) {
			$products = sprintf(
				/* translators: %s: Number of products. */
				_n( '%s product', '%s products', $on, 'external-products-currency-for-woocommerce' ),
				number_format_i18n( $on )
			);
			if ( 'name-shops' === $run['job'] ) {
				$text = sprintf(
					/* translators: 1: Shops, e.g. "5 shops". 2: Products, e.g. "3 products". */
					__( 'Done. Named %1$s on %2$s.', 'external-products-currency-for-woocommerce' ),
					sprintf(
						/* translators: %s: Number of shops. */
						_n( '%s shop', '%s shops', $named, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $named )
					),
					$products
				);
			} else {
				$text = sprintf(
					/* translators: 1: Shops, e.g. "5 shops". 2: Products, e.g. "3 products". */
					__( 'Done. Found %1$s on %2$s.', 'external-products-currency-for-woocommerce' ),
					sprintf(
						/* translators: %s: Number of shops. */
						_n( '%s shop', '%s shops', $found, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $found )
					),
					$products
				);
			}
			if ( $this->ai->uses_credits() ) {
				$used  = max( 0, (int) $run['credits'] - (int) $run['refunded'] );
				$text .= ' ' . sprintf(
					/* translators: %s: Number of credits. */
					_n( '%s credit used.', '%s credits used.', $used, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $used )
				);
			}
			return $text;
		}

		/**
		 * Render one result row.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $run  The run.
		 * @param int   $pid  Product ID.
		 * @param array $item The item.
		 *
		 * @return string
		 */
		public function render_item( $run, $pid, $item ) {
			$names  = ( 'name-shops' === $run['job'] );
			$used   = max( 0, (int) $item['credits'] - (int) $item['refunded'] );
			$credit = ( $this->ai->uses_credits() ? $this->ai->credits_text( $used ) : '' );
			$cost   = $this->ai->cost_text( $run['job'], 1 );
			$label  = '';
			$text   = '';
			$action = '';
			switch ( $item['state'] ) {
				case 'waiting':
					$label = __( 'Waiting', 'external-products-currency-for-woocommerce' );
					break;
				case 'busy':
					$label = ( $names ? __( 'Naming', 'external-products-currency-for-woocommerce' ) : __( 'Searching', 'external-products-currency-for-woocommerce' ) );
					$text  = ( $names ? '' : __( 'Searching shops in your store\'s country first...', 'external-products-currency-for-woocommerce' ) );
					break;
				case 'found':
					$count  = count( $item['shops'] );
					$label  = sprintf(
						/* translators: %s: Number of shops. */
						_n( '%s shop found', '%s shops found', $count, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $count )
					);
					$text   = $credit;
					$action = '<a class="btn btn-primary btn-sm" href="' . esc_url( add_query_arg( 'alg_wc_aep_ai_run', $run['id'], (string) get_edit_post_link( $pid, 'raw' ) ) . '#alg_wc_aep_where_to_buy_data' ) . '">' . esc_html__( 'Review and add', 'external-products-currency-for-woocommerce' ) . '</a>';
					break;
				case 'named':
					$count = count( $item['names'] );
					$label = sprintf(
						/* translators: %s: Number of shops. */
						_n( '%s shop named', '%s shops named', $count, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $count )
					);
					$list  = array();
					foreach ( $item['names'] as $name ) {
						$list[] = alg_wc_aep_get_shop_domain( $name['url'] ) . ': ' . trim( ( isset( $name['shop'] ) ? $name['shop'] : '' ) . ( isset( $name['button_text'] ) ? ' / ' . $name['button_text'] : '' ), ' /' );
					}
					$text   = implode( '; ', $list );
					$action = ( ! empty( $item['applied'] ) ?
						'<span class="muted">' . esc_html__( 'Added', 'external-products-currency-for-woocommerce' ) . '</span>' :
						$this->form_button( $run, 'apply', __( 'Add names', 'external-products-currency-for-woocommerce' ), $pid, 'btn btn-primary btn-sm' ) );
					break;
				case 'none':
					$label = __( 'Nothing new', 'external-products-currency-for-woocommerce' );
					if ( $names ) {
						$text = __( 'No name to add.', 'external-products-currency-for-woocommerce' );
					} else {
						$text = __( 'No other shop sells this exact product.', 'external-products-currency-for-woocommerce' );
						if ( $this->ai->uses_credits() && $item['searches'] > 0 ) {
							$text .= ' ' . sprintf(
								/* translators: 1: Credits, e.g. "20 credits". 2: Number of searches. */
								_n( '%1$s for %2$s search, nothing more charged.', '%1$s for %2$s searches, nothing more charged.', (int) $item['searches'], 'external-products-currency-for-woocommerce' ),
								$credit,
								number_format_i18n( (int) $item['searches'] )
							);
						}
					}
					break;
				case 'skipped':
					$label  = __( 'Skipped', 'external-products-currency-for-woocommerce' );
					$text   = __( 'You edited this product after the run started, so it was left alone. Nothing was charged.', 'external-products-currency-for-woocommerce' );
					$action = $this->form_button( $run, 'retry', trim( ( $names ? __( 'Name again', 'external-products-currency-for-woocommerce' ) : __( 'Search again', 'external-products-currency-for-woocommerce' ) ) . ( '' !== $cost ? ', ' . $cost : '' ) ), $pid );
					break;
				case 'gone':
					$label = __( 'Skipped', 'external-products-currency-for-woocommerce' );
					$text  = __( 'This product was deleted.', 'external-products-currency-for-woocommerce' );
					break;
				case 'failed':
					$label  = __( 'Failed', 'external-products-currency-for-woocommerce' );
					$text   = $item['message'];
					$action = $this->form_button( $run, 'retry', trim( __( 'Retry', 'external-products-currency-for-woocommerce' ) . ( '' !== $cost ? ', ' . $cost : '' ) ), $pid );
					break;
			}
			$chips = array(
				'busy'    => 'chip-info',
				'found'   => 'chip-ok',
				'named'   => 'chip-ok',
				'skipped' => 'chip-warn',
				'gone'    => 'chip-warn',
				'failed'  => 'chip-bad',
			);
			$edit  = get_edit_post_link( $pid );
			return '<div class="row" role="listitem" data-product="' . esc_attr( $pid ) . '" data-state="' . esc_attr( $item['state'] ) . '">' .
				'<div class="row-main"><p class="row-title">' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $item['name'] ) . '</a>' : esc_html( $item['name'] ) ) .
				' <span class="chip ' . esc_attr( isset( $chips[ $item['state'] ] ) ? $chips[ $item['state'] ] : '' ) . '">' . esc_html( $label ) . '</span></p>' .
				( '' !== $text ? '<p class="row-meta">' . esc_html( $text ) . '</p>' : '' ) . '</div>' .
				'<div class="row-actions">' . $action . '</div></div>';
		}

		/**
		 * Do a run action (Stop, Continue, Retry, Add names), from a form or REST.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id      Run ID.
		 * @param string $do      stop, continue, retry or apply.
		 * @param int    $product Product ID.
		 *
		 * @return string|WP_Error Message.
		 */
		public function action( $id, $do, $product = 0 ) {
			if ( ! $this->get_run( $id ) ) {
				return new WP_Error( 'alg_wc_aep_ai_run', __( 'This AI run is over (results are kept for 7 days).', 'external-products-currency-for-woocommerce' ), array( 'status' => 404 ) );
			}
			switch ( $do ) {
				case 'stop':
					$this->stop( $id );
					return __( 'Stopping after the product being worked on.', 'external-products-currency-for-woocommerce' );
				case 'continue':
					$res = $this->resume( $id );
					return ( is_wp_error( $res ) ? $res : __( 'The run goes on.', 'external-products-currency-for-woocommerce' ) );
				case 'retry':
					$res = $this->retry( $id, (int) $product );
					return ( is_wp_error( $res ) ? $res : __( 'The product waits for its turn again.', 'external-products-currency-for-woocommerce' ) );
				case 'apply':
					$filled = $this->apply_names( $id, (int) $product );
					return sprintf(
						/* translators: %s: Number of fields. */
						_n( '%s name or button text added.', '%s names and button texts added.', $filled, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $filled )
					);
			}
			return new WP_Error( 'alg_wc_aep_ai_action', __( 'Unknown action.', 'external-products-currency-for-woocommerce' ), array( 'status' => 400 ) );
		}

		/**
		 * Handle the run forms (no JavaScript): start, stop, continue, retry, add names.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function handle_form() {
			if ( ! current_user_can( self::CAP ) || ! check_admin_referer( self::ACTION, '_alg_wc_aep_ai_nonce' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to run AI jobs.', 'external-products-currency-for-woocommerce' ), '', array( 'response' => 403 ) );
			}
			$do  = ( isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '' );
			$key = 'alg_wc_aep_ai_flash_' . get_current_user_id();
			if ( 'start' === $do ) {
				$job       = ( isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '' );
				$selection = get_transient( $this->selection_key() );
				$run       = ( is_array( $selection ) && $job === $selection['job'] ? $this->start( $job, $selection['ids'] ) : new WP_Error( 'alg_wc_aep_ai_selection', __( 'Pick the products again on Products, then choose the AI action in Bulk actions.', 'external-products-currency-for-woocommerce' ) ) );
				if ( is_wp_error( $run ) ) {
					set_transient(
						$key,
						array(
							'type'    => 'error',
							'message' => $run->get_error_message(),
						),
						MINUTE_IN_SECONDS * 5
					);
					wp_safe_redirect( $this->page_url() );
					exit;
				}
				delete_transient( $this->selection_key() );
				wp_safe_redirect( $this->page_url( array( 'run' => $run['id'] ) ) );
				exit;
			}
			$id  = ( isset( $_POST['run'] ) ? sanitize_key( wp_unslash( $_POST['run'] ) ) : '' );
			$res = $this->action( $id, $do, ( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0 ) );
			set_transient(
				$key,
				array(
					'type'    => ( is_wp_error( $res ) ? 'error' : 'success' ),
					'message' => ( is_wp_error( $res ) ? $res->get_error_message() : $res ),
				),
				MINUTE_IN_SECONDS * 5
			);
			wp_safe_redirect( $this->page_url( array( 'run' => $id ) ) );
			exit;
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * REST.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Register the REST routes of runs (`manage_woocommerce` and the REST nonce).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function register_routes() {
			register_rest_route(
				Alg_WC_AEP_AI::NS,
				'/ai/runs/(?P<id>[a-z0-9]+)',
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'rest_get' ),
					'permission_callback' => array( $this->ai, 'rest_can_manage' ),
				)
			);
			register_rest_route(
				Alg_WC_AEP_AI::NS,
				'/ai/runs/(?P<id>[a-z0-9]+)/(?P<do>stop|continue|retry|apply)',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_action' ),
					'permission_callback' => array( $this->ai, 'rest_can_manage' ),
					'args'                => array(
						'product' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
					),
				)
			);
		}

		/**
		 * Get a run as a REST answer: status, numbers and the screen part.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $run     The run.
		 * @param string $message Message.
		 *
		 * @return array
		 */
		public function rest_data( $run, $message = '' ) {
			return array(
				'id'      => $run['id'],
				'job'     => $run['job'],
				'status'  => $run['status'],
				'done'    => $this->done_count( $run ),
				'total'   => count( $run['items'] ),
				'waiting' => count( $run['queue'] ),
				'credits' => max( 0, (int) $run['credits'] - (int) $run['refunded'] ),
				'message' => $message,
				'html'    => $this->render_run( $run ),
			);
		}

		/**
		 * REST: get a run.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request.
		 *
		 * @return WP_REST_Response
		 */
		public function rest_get( $request ) {
			$run = $this->get_run( (string) $request['id'] );
			if ( ! $run ) {
				return $this->ai->rest_error( new WP_Error( 'alg_wc_aep_ai_run', __( 'This AI run is over (results are kept for 7 days).', 'external-products-currency-for-woocommerce' ), array( 'status' => 404 ) ) );
			}
			return new WP_REST_Response( $this->rest_data( $run ) );
		}

		/**
		 * REST: Stop, Continue, Retry or Add names.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request: product (for retry and apply).
		 *
		 * @return WP_REST_Response
		 */
		public function rest_action( $request ) {
			$id  = (string) $request['id'];
			$res = $this->action( $id, (string) $request['do'], (int) $request->get_param( 'product' ) );
			if ( is_wp_error( $res ) ) {
				return $this->ai->rest_error( $res );
			}
			return new WP_REST_Response( $this->rest_data( $this->get_run( $id ), $res ) );
		}
	}

endif;

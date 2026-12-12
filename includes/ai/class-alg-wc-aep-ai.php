<?php
/**
 * Advanced External Products for WooCommerce - AI Class
 *
 * AI on WPFactory AI credits, through the bundled wpfactory/wpfactory-ai library (one site connection and one wallet
 * for every WPFactory plugin): Find shops (A1), Write product text (A2), Name shops (A3) and the paid link note (A4).
 * Free and Pro alike. Nothing is sent until an administrator connects the site on the AI Credits screen and a user
 * starts a job. Answers are suggestions: nothing here saves a product.
 *
 * This class holds the prompts, the tool schemas, link cleaning and checks, cost estimates, refunds and the REST
 * routes `alg-wc-aep/v1/ai/*`. The screens are in `Alg_WC_AEP_AI_Admin`, the bulk runs in `Alg_WC_AEP_AI_Bulk`.
 *
 * Filters:
 * - `alg_wc_aep_ai_complete` ( null, $body, $task, $context ): return an answer (an Anthropic message, or an array
 *   with `message`, `request_id`, `credits`, `balance`) or a WP_Error to skip WPFactory AI, for tests or for another
 *   AI service.
 * - `alg_wc_aep_ai_refund` ( null, $request_id ): return a refund answer (an array with `refunded`) or a WP_Error to
 *   skip WPFactory AI, for tests.
 * - `alg_wc_aep_ai_uses_credits` ( true ): false when the answers come from another AI service (no credits shown).
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_AI' ) ) :

	/**
	 * Alg_WC_AEP_AI class.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_AI {

		/**
		 * Product ID on the WPFactory AI server.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const PRODUCT = 'external-products';

		/**
		 * REST namespace.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const NS = 'alg-wc-aep/v1';

		/**
		 * Model for every job.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const MODEL = 'claude-haiku-5-5';

		/**
		 * Web searches a Find shops job may run.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const SEARCHES = 3;

		/**
		 * Shop rows named in one call.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const NAME_BATCH = 30;

		/**
		 * Suggested shops shown at most per product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const MAX_SHOPS = 5;

		/**
		 * Free credits each WPFactory AI account gets per month for this plugin (set on the server).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const FREE_MONTHLY = 100;

		/**
		 * Product meta: the short description from before "Write with AI" replaced it (for Undo).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const META_PREV_EXCERPT = '_alg_wc_aep_ai_prev_excerpt';

		/**
		 * Admin screens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_AI_Admin|null
		 */
		public $admin = null;

		/**
		 * Bulk runs.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_AI_Bulk
		 */
		public $bulk;

		/**
		 * Loaded instance.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_AI|null
		 */
		protected static $instance = null;

		/**
		 * Get the loaded instance.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return Alg_WC_AEP_AI
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			self::$instance = $this;

			add_action( 'init', array( $this, 'register_product' ), 5 );
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );

			// Background jobs run on cron and AJAX requests too.
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-ai-bulk.php';
			$this->bulk = new Alg_WC_AEP_AI_Bulk( $this );

			if ( is_admin() ) {
				require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-ai-admin.php';
				$this->admin = new Alg_WC_AEP_AI_Admin( $this );
			}
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Library and connection.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the WPFactory AI library, when bundled.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return object|null
		 */
		public function library() {
			return ( function_exists( 'wpfactory_ai' ) ? wpfactory_ai() : null );
		}

		/**
		 * Register this plugin with the library, so it shows on the AI Credits screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function register_product() {
			if ( $this->library() ) {
				$this->library()->register_product( self::PRODUCT, array( 'name' => ( defined( 'ALG_WC_AEP_ADMIN_NAME' ) ? ALG_WC_AEP_ADMIN_NAME : 'Affiliate & External Products' ) ) );
			}
		}

		/**
		 * Is something else answering AI requests (tests, or another AI service through the filter).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function handled_elsewhere() {
			return (bool) has_filter( 'alg_wc_aep_ai_complete' );
		}

		/**
		 * Is AI available in this copy (the library, or another AI service).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_available() {
			return ( null !== $this->library() || $this->handled_elsewhere() );
		}

		/**
		 * Can an AI button ask the AI now.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function ready() {
			return ( $this->handled_elsewhere() || ( $this->library() && $this->library()->is_connected() ) );
		}

		/**
		 * Are the answers paid with WPFactory AI credits (costs and the credits link are shown).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function uses_credits() {
			/**
			 * Whether AI answers are paid with WPFactory AI credits. False when another AI service answers through
			 * `alg_wc_aep_ai_complete`: no costs and no credits link are shown then.
			 *
			 * @since 2.7.0
			 *
			 * @param bool $uses_credits Uses credits.
			 */
			return (bool) apply_filters( 'alg_wc_aep_ai_uses_credits', true );
		}

		/**
		 * Can the current user connect the site and buy credits (the AI Credits screen).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function can_connect() {
			return current_user_can( (string) apply_filters( 'wpfactory_ai_capability', 'manage_options' ) ); // phpcs:ignore WordPress.WP.Capabilities.Undetermined
		}

		/**
		 * Get the AI Credits screen URL (connect, credits, buy).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function screen_url() {
			return ( $this->library() ? (string) $this->library()->admin_url() : admin_url() );
		}

		/**
		 * Get the URL where credits are bought.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function buy_url() {
			return ( $this->library() ? (string) $this->library()->buy_url() : admin_url() );
		}

		/**
		 * Get the free credits a month (as set on the server).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return int
		 */
		public function free_monthly() {
			/**
			 * Free WPFactory AI credits each account gets per month for this plugin (as set on the server).
			 *
			 * @since 2.7.0
			 *
			 * @param int $credits Credits.
			 */
			return (int) apply_filters( 'alg_wc_aep_ai_free_monthly', self::FREE_MONTHLY );
		}

		/**
		 * Get the credits left, from the library's cache only (no request to the server, so pages stay fast).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return int|null Null when unknown.
		 */
		public function cached_balance() {
			if ( ! $this->library() || ! $this->library()->is_connected() ) {
				return null;
			}
			$cached = get_transient( 'wpfactory_ai_balance_' . self::PRODUCT );
			return ( is_array( $cached ) && isset( $cached['balance'] ) ? (int) $cached['balance'] : null );
		}

		/**
		 * Get the credits left, asking the server when the cache is old.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return int|null Null when unknown.
		 */
		public function balance() {
			if ( ! $this->library() || ! $this->library()->is_connected() ) {
				return null;
			}
			$b = $this->library()->balance( self::PRODUCT );
			return ( is_array( $b ) && isset( $b['balance'] ) ? (int) $b['balance'] : null );
		}

		/**
		 * Get the error for a site that is not connected, with the "Turn on AI" link for people who may connect.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return WP_Error
		 */
		public function not_connected() {
			$can = $this->can_connect();
			return new WP_Error(
				'alg_wc_aep_ai_not_connected',
				( $can ?
					__( 'AI is not turned on yet. Connect this site to WPFactory AI first; nothing is sent before that.', 'external-products-currency-for-woocommerce' ) :
					__( 'AI is not turned on yet. Ask a site administrator to connect this site to WPFactory AI.', 'external-products-currency-for-woocommerce' ) ),
				array(
					'status' => 409,
					'link'   => ( $can ? $this->screen_url() : '' ),
					'label'  => ( $can ? __( 'Turn on AI', 'external-products-currency-for-woocommerce' ) : '' ),
				)
			);
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Costs.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the cost estimate of a job, in credits.
		 *
		 * Find shops: 10 credits per web search on the server (3 at most) plus reading the results, about 25 to 35 a
		 * product. Write product text: about 2. Name shops: 1 per call of up to 30 rows. Paid link note: 1.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job   find-shops, product-text, name-shops or link-note.
		 * @param int    $count Products (find-shops), rows (name-shops), else 1.
		 *
		 * @return array `credits` (typical), `min`, `max`.
		 */
		public function estimate( $job, $count = 1 ) {
			$count = max( 1, (int) $count );
			switch ( $job ) {
				case 'find-shops':
					$res = array(
						'credits' => 30 * $count,
						'min'     => 25 * $count,
						'max'     => 35 * $count,
					);
					break;
				case 'product-text':
					$res = array(
						'credits' => 2,
						'min'     => 1,
						'max'     => 3,
					);
					break;
				case 'name-shops':
					$calls = (int) ceil( $count / self::NAME_BATCH );
					$res   = array(
						'credits' => $calls,
						'min'     => $calls,
						'max'     => 2 * $calls,
					);
					break;
				default:
					$res = array(
						'credits' => 1,
						'min'     => 1,
						'max'     => 1,
					);
			}
			/**
			 * Filters the cost estimate of an AI job.
			 *
			 * @since 2.7.0
			 *
			 * @param array  $res   `credits`, `min`, `max`.
			 * @param string $job   Job.
			 * @param int    $count Products or rows.
			 */
			return (array) apply_filters( 'alg_wc_aep_ai_estimate', $res, $job, $count );
		}

		/**
		 * Get the cost of a job as shown on its button: "about 30 credits".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job   Job.
		 * @param int    $count Products or rows.
		 *
		 * @return string Empty when no credits are used.
		 */
		public function cost_text( $job, $count = 1 ) {
			if ( ! $this->uses_credits() ) {
				return '';
			}
			$credits = (int) $this->estimate( $job, $count )['credits'];
			return sprintf(
				/* translators: %s: Number of credits. */
				_n( 'about %s credit', 'about %s credits', $credits, 'external-products-currency-for-woocommerce' ),
				number_format_i18n( $credits )
			);
		}

		/**
		 * Get a number of credits as text: "123 credits".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param int|null $credits Credits.
		 *
		 * @return string Empty when unknown.
		 */
		public function credits_text( $credits ) {
			if ( null === $credits ) {
				return '';
			}
			return sprintf(
				/* translators: %s: Number of credits. */
				_n( '%s credit', '%s credits', (int) $credits, 'external-products-currency-for-woocommerce' ),
				number_format_i18n( (int) $credits )
			);
		}

		/**
		 * Get the line under an AI button: credits left, or the free credits for a site that is not connected yet.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function balance_hint() {
			if ( ! $this->uses_credits() ) {
				return '';
			}
			$balance = $this->cached_balance();
			if ( null !== $balance ) {
				return sprintf(
					/* translators: %s: Number of credits. */
					_n( 'You have %s credit left.', 'You have %s credits left.', $balance, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $balance )
				);
			}
			return sprintf(
				/* translators: %s: Number of free credits. */
				__( 'Each account gets %s free credits a month on a live site (1 credit is 1 US cent).', 'external-products-currency-for-woocommerce' ),
				number_format_i18n( $this->free_monthly() )
			);
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Calls and refunds.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Ask the AI.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $task    Task shown in usage: find-shops, product-text, name-shops or link-note.
		 * @param array  $body    Anthropic Messages API body.
		 * @param array  $context What the job is about (product ID), for the filter.
		 *
		 * @return array|WP_Error `message`, `request_id` ('' when answered elsewhere), `credits` and `balance` (null when
		 *                        answered elsewhere). Errors are plain and ready to show; nothing is charged on errors.
		 */
		public function complete( $task, $body, $context = array() ) {
			/**
			 * Answers an AI request without WPFactory AI (tests, or another AI service): an Anthropic message, an array
			 * with `message`, `request_id`, `credits` and `balance`, or a WP_Error. Null asks WPFactory AI.
			 *
			 * @since 2.7.0
			 *
			 * @param null|array|WP_Error $result  Null.
			 * @param array               $body    Anthropic Messages API body.
			 * @param string              $task    Task.
			 * @param array               $context Context (`product_id`).
			 */
			$result = apply_filters( 'alg_wc_aep_ai_complete', null, $body, $task, $context );
			if ( is_wp_error( $result ) ) {
				return $this->map_error( $result );
			}
			if ( is_array( $result ) ) {
				return $this->normalize( $result );
			}
			$ai = $this->library();
			if ( ! $ai ) {
				return new WP_Error( 'alg_wc_aep_ai_missing', __( 'AI is not available in this copy of the plugin.', 'external-products-currency-for-woocommerce' ), array( 'status' => 500 ) );
			}
			if ( ! $ai->is_connected() ) {
				return $this->not_connected();
			}
			$r = $ai->call( self::PRODUCT, $body, array( 'task' => $task ) );
			return ( is_wp_error( $r ) ? $this->map_error( $r ) : $this->normalize( $r ) );
		}

		/**
		 * Normalize an answer.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $r Library answer, or an Anthropic message.
		 *
		 * @return array
		 */
		public function normalize( $r ) {
			if ( isset( $r['message'] ) && is_array( $r['message'] ) ) {
				return array(
					'message'    => $r['message'],
					'request_id' => ( isset( $r['request_id'] ) ? (string) $r['request_id'] : '' ),
					'credits'    => ( isset( $r['credits'] ) && null !== $r['credits'] ? (int) $r['credits'] : null ),
					'balance'    => ( isset( $r['balance'] ) && null !== $r['balance'] ? (int) $r['balance'] : null ),
				);
			}
			return array(
				'message'    => $r,
				'request_id' => '',
				'credits'    => null,
				'balance'    => null,
			);
		}

		/**
		 * Turn a library error into a plain error with a status, a link and whether a retry may help.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_Error $error Error.
		 *
		 * @return WP_Error
		 */
		public function map_error( $error ) {
			$code = $error->get_error_code();
			$data = (array) $error->get_error_data();
			if ( 'wpfactory_ai_insufficient_credits' === $code ) {
				$needed = (int) ( isset( $data['estimate'] ) ? $data['estimate'] : 0 );
				$left   = (int) ( isset( $data['balance'] ) ? $data['balance'] : 0 );
				return new WP_Error(
					'alg_wc_aep_ai_low_credits',
					sprintf(
						/* translators: 1: Credits needed. 2: Credits left. */
						__( 'Not enough AI credits: this needs about %1$s and %2$s are left. Nothing was charged.', 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $needed ),
						number_format_i18n( $left )
					),
					array(
						'status' => 402,
						'link'   => ( $this->can_connect() ? $this->buy_url() : '' ),
						'label'  => ( $this->can_connect() ? __( 'Buy credits', 'external-products-currency-for-woocommerce' ) : '' ),
						'needed' => $needed,
						'left'   => $left,
					)
				);
			}
			if ( 'wpfactory_ai_not_connected' === $code || 'alg_wc_aep_ai_not_connected' === $code ) {
				return $this->not_connected();
			}
			if ( 0 === strpos( $code, 'alg_wc_aep_ai_' ) ) {
				return $error;
			}
			$message = trim( wp_strip_all_tags( $error->get_error_message() ) );
			if ( '' === $message ) {
				$message = __( 'The AI could not answer right now.', 'external-products-currency-for-woocommerce' );
			}
			if ( false === stripos( $message, 'charged' ) ) {
				$message .= ' ' . __( 'Nothing was charged.', 'external-products-currency-for-woocommerce' );
			}
			return new WP_Error(
				'alg_wc_aep_ai_error',
				$message,
				array(
					'status' => ( isset( $data['status'] ) && (int) $data['status'] >= 400 ? (int) $data['status'] : 502 ),
					'retry'  => true,
				)
			);
		}

		/**
		 * Ask for the credits of a failed request back.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $request_id Request ID from `complete()`.
		 *
		 * @return array `refunded` (credits given back), `code` (refunded, already_refunded, refund_too_late,
		 *               not_refundable, refund_limit, error or none) and `message` (plain words, empty for none).
		 */
		public function refund( $request_id ) {
			$request_id = (string) $request_id;
			if ( '' === $request_id ) {
				return array(
					'refunded' => 0,
					'code'     => 'none',
					'message'  => '',
				);
			}
			/**
			 * Answers a refund without WPFactory AI (tests): an array with `refunded`, or a WP_Error. Null asks
			 * WPFactory AI.
			 *
			 * @since 2.7.0
			 *
			 * @param null|array|WP_Error $result     Null.
			 * @param string              $request_id Request ID.
			 */
			$r = apply_filters( 'alg_wc_aep_ai_refund', null, $request_id );
			if ( null === $r ) {
				$r = ( $this->library() ? $this->library()->refund( $request_id ) : new WP_Error( 'alg_wc_aep_ai_missing', '' ) );
			}
			if ( is_wp_error( $r ) ) {
				$code = preg_replace( '/^wpfactory_ai_/', '', (string) $r->get_error_code() );
				if ( ! in_array( $code, array( 'already_refunded', 'refund_too_late', 'not_refundable', 'refund_limit' ), true ) ) {
					$code = 'error';
				}
				$refunded = 0;
			} else {
				$refunded = (int) ( is_array( $r ) && isset( $r['refunded'] ) ? $r['refunded'] : 0 );
				$code     = ( $refunded > 0 ? 'refunded' : 'error' );
			}
			$res = array(
				'refunded' => $refunded,
				'code'     => $code,
				'message'  => $this->refund_message( $code, $refunded ),
			);
			/**
			 * Fires after the plugin asked for the credits of a failed AI request back.
			 *
			 * @since 2.7.0
			 *
			 * @param array  $res        `refunded`, `code`, `message`.
			 * @param string $request_id Request ID.
			 */
			do_action( 'alg_wc_aep_ai_refunded', $res, $request_id );
			return $res;
		}

		/**
		 * Get the plain words for a refund answer. "Credits returned" only when credits really came back.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $code     Refund code.
		 * @param int    $refunded Credits given back.
		 *
		 * @return string
		 */
		public function refund_message( $code, $refunded = 0 ) {
			switch ( $code ) {
				case 'refunded':
					return sprintf(
						/* translators: %s: Number of credits. */
						_n( '%s credit returned.', '%s credits returned.', $refunded, 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $refunded )
					);
				case 'already_refunded':
					return __( 'The credits of this request were given back before.', 'external-products-currency-for-woocommerce' );
				case 'refund_too_late':
					return __( 'The credits could not be given back: that is possible only within 30 minutes of the request.', 'external-products-currency-for-woocommerce' );
				case 'not_refundable':
					return __( 'Nothing was charged for this request, so there is nothing to give back.', 'external-products-currency-for-woocommerce' );
				case 'refund_limit':
					return __( 'The credits could not be given back: your WPFactory AI account reached its limit for refunds for now. Contact WPFactory support if this keeps happening.', 'external-products-currency-for-woocommerce' );
				case 'none':
					return '';
			}
			return __( 'The credits could not be given back right now.', 'external-products-currency-for-woocommerce' );
		}

		/**
		 * An answer that cannot be used: ask for its credits back and say what happened.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $r       Result of `complete()`.
		 * @param string $why     Technical reason (logged through the action only).
		 * @param string $message Plain message, before the refund words.
		 *
		 * @return WP_Error With `refunded`, `refund` (code), `charged` and `retry` in its data.
		 */
		public function fail( $r, $why, $message = '' ) {
			$refund  = $this->refund( isset( $r['request_id'] ) ? $r['request_id'] : '' );
			$message = ( '' !== $message ? $message : __( 'The AI answer could not be used.', 'external-products-currency-for-woocommerce' ) );
			if ( '' !== $refund['message'] ) {
				$message .= ' ' . $refund['message'];
			}
			/**
			 * An AI answer could not be used.
			 *
			 * @since 2.7.0
			 *
			 * @param string $why    Reason (no_tool, empty, bad_input).
			 * @param array  $refund Refund answer.
			 * @param array  $r      Result of `complete()`.
			 */
			do_action( 'alg_wc_aep_ai_failed', $why, $refund, $r );
			return new WP_Error(
				'alg_wc_aep_ai_bad_answer',
				$message,
				array(
					'status'     => 502,
					'retry'      => true,
					'why'        => $why,
					'refunded'   => $refund['refunded'],
					'refund'     => $refund['code'],
					'charged'    => ( isset( $r['credits'] ) ? $r['credits'] : null ),
					'request_id' => ( isset( $r['request_id'] ) ? (string) $r['request_id'] : '' ),
				)
			);
		}

		/**
		 * Get the input of our tool from an answer.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $message Anthropic message.
		 * @param string $name    Tool name.
		 *
		 * @return array|null Null when the answer has no tool_use block for the tool.
		 */
		public function tool_input( $message, $name ) {
			foreach ( (array) ( isset( $message['content'] ) ? $message['content'] : array() ) as $block ) {
				if ( is_array( $block ) && isset( $block['type'], $block['name'] ) && 'tool_use' === $block['type'] && $name === $block['name'] ) {
					return ( isset( $block['input'] ) && is_array( $block['input'] ) ? $block['input'] : array() );
				}
			}
			return null;
		}

		/**
		 * Get the number of web searches an answer ran.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $message Anthropic message.
		 *
		 * @return int
		 */
		public function searches( $message ) {
			return (int) ( isset( $message['usage']['server_tool_use']['web_search_requests'] ) ? $message['usage']['server_tool_use']['web_search_requests'] : 0 );
		}

		/**
		 * Did the web fetch of an answer fail (or not run).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $message Anthropic message.
		 *
		 * @return bool
		 */
		public function fetch_failed( $message ) {
			$fetched = false;
			foreach ( (array) ( isset( $message['content'] ) ? $message['content'] : array() ) as $block ) {
				if ( ! is_array( $block ) || ! isset( $block['type'] ) || 'web_fetch_tool_result' !== $block['type'] ) {
					continue;
				}
				$type = ( isset( $block['content']['type'] ) ? (string) $block['content']['type'] : '' );
				if ( false !== strpos( $type, 'error' ) ) {
					return true;
				}
				$fetched = true;
			}
			return ! $fetched;
		}

		/**
		 * Get the request body for a job.
		 *
		 * Jobs with web tools let the model choose (`tool_choice` auto) and name our tool in the prompt: a forced tool
		 * makes Haiku skip the search. Tool versions on Haiku: web_search_20250305 and web_fetch_20250910, no beta header.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $system     System prompt.
		 * @param string $user       User message.
		 * @param array  $tool       Our tool (name, description, input_schema).
		 * @param array  $web_tools  Web tools (server tools), empty for none.
		 * @param int    $max_tokens Output tokens at most.
		 *
		 * @return array
		 */
		public function body( $system, $user, $tool, $web_tools, $max_tokens ) {
			$body = array(
				'model'       => self::MODEL,
				'max_tokens'  => (int) $max_tokens,
				'system'      => $system,
				'messages'    => array(
					array(
						'role'    => 'user',
						'content' => $user,
					),
				),
				'tools'       => array_merge( array_values( $web_tools ), array( $tool ) ),
				'tool_choice' => ( empty( $web_tools ) ?
					array(
						'type' => 'tool',
						'name' => $tool['name'],
					) :
					array( 'type' => 'auto' ) ),
			);
			/**
			 * Filters an AI request body.
			 *
			 * @since 2.7.0
			 *
			 * @param array  $body Anthropic Messages API body.
			 * @param string $tool Our tool's name.
			 */
			return (array) apply_filters( 'alg_wc_aep_ai_request_body', $body, $tool['name'] );
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Links.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the tracking parameters removed from a link before it is sent to the AI (and from links the AI suggests).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link (its saved shop's own tag parameter is added).
		 *
		 * @return array Lowercase names; any `utm_*` parameter goes too.
		 */
		public function tracking_params( $url = '' ) {
			$params = array( 'tag', 'ref', 'aff', 'affid', 'affiliate', 'clickref', 'subid', 'irclickid' );
			if ( '' !== $url && class_exists( 'Alg_WC_AEP_Saved_Shops' ) ) {
				$shop = Alg_WC_AEP_Saved_Shops::get_shop( $url );
				if ( $shop && '' !== $shop['tag_name'] ) {
					$params[] = strtolower( $shop['tag_name'] );
				}
			}
			/**
			 * Filters the tracking parameters removed from links before they are sent to the AI.
			 *
			 * @since 2.7.0
			 *
			 * @param array  $params Lowercase parameter names.
			 * @param string $url    The link.
			 */
			return array_values( array_unique( array_map( 'strtolower', (array) apply_filters( 'alg_wc_aep_ai_tracking_params', $params, $url ) ) ) );
		}

		/**
		 * Clean a link: tracking parameters and the fragment removed, everything else kept in order.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link.
		 *
		 * @return string
		 */
		public function clean_link( $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				return '';
			}
			$pos = strpos( $url, '#' );
			if ( false !== $pos ) {
				$url = substr( $url, 0, $pos );
			}
			$pos = strpos( $url, '?' );
			if ( false === $pos ) {
				return $url;
			}
			$base  = substr( $url, 0, $pos );
			$drop  = $this->tracking_params( $url );
			$keep  = array();
			$query = substr( $url, $pos + 1 );
			foreach ( explode( '&', $query ) as $pair ) {
				if ( '' === $pair ) {
					continue;
				}
				$parts = explode( '=', $pair, 2 );
				$name  = strtolower( rawurldecode( $parts[0] ) );
				if ( in_array( $name, $drop, true ) || 0 === strpos( $name, 'utm_' ) ) {
					continue;
				}
				$keep[] = $pair;
			}
			return $base . ( empty( $keep ) ? '' : '?' . implode( '&', $keep ) );
		}

		/**
		 * Is a link a search page (a shop's or a search engine's), not a product page.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link.
		 *
		 * @return bool
		 */
		public function is_search_page( $url ) {
			$path  = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			if ( preg_match( '#(^|/)(s|sch|search|searches|searchresults?|suche|recherche|buscar|busca|ricerca|zoeken|szukaj|catalogsearch|find)(/|\.|$)#', $path ) ) {
				return true;
			}
			if ( '' !== $query ) {
				$keys = array();
				foreach ( explode( '&', $query ) as $pair ) {
					$keys[] = strtolower( rawurldecode( explode( '=', $pair, 2 )[0] ) );
				}
				if ( array_intersect( $keys, array( 'q', 's', 'k', 'query', 'search', 'keyword', 'keywords', 'searchterm', 'search_query', 'sq', 'term' ) ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Check a link the AI suggested: https, a real host, not a search page, not this store.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link.
		 *
		 * @return string|WP_Error The clean link, or why it is left out: https, host, search or own.
		 */
		public function check_link( $url ) {
			$url = $this->clean_link( $url );
			if ( ! preg_match( '#^https://#i', $url ) ) {
				return new WP_Error( 'https' );
			}
			$url  = Alg_WC_AEP_Shops::clean_url( $url );
			$host = ( '' !== $url ? strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) : '' );
			if (
				'' === $host ||
				filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ||
				! preg_match( '/\.(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $host ) ||
				preg_match( '/(^|\.)(localhost|local|internal|invalid|lan|home|corp)$/', $host )
			) {
				return new WP_Error( 'host' );
			}
			if ( $this->is_search_page( $url ) ) {
				return new WP_Error( 'search' );
			}
			$own = alg_wc_aep_get_shop_domain( home_url() );
			if ( '' !== $own && alg_wc_aep_get_shop_domain( $url ) === $own ) {
				return new WP_Error( 'own' );
			}
			return $url;
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * What is sent.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the store: name, country, language and currency. No customer or order data.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public function store_context() {
			$locale  = get_locale();
			$country = ( function_exists( 'WC' ) && WC()->countries ? (string) WC()->countries->get_base_country() : '' );
			return array(
				'name'     => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'country'  => $country,
				'locale'   => $locale,
				'language' => $this->language_name( $locale ),
				'currency' => get_woocommerce_currency(),
			);
		}

		/**
		 * Get the English name of a language for the prompt ("German" for de_DE), or the locale code.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $locale Locale.
		 *
		 * @return string
		 */
		public function language_name( $locale ) {
			if ( class_exists( 'Locale' ) ) {
				$name = Locale::getDisplayLanguage( $locale, 'en' );
				if ( is_string( $name ) && '' !== $name && strtolower( $name ) !== strtolower( $locale ) ) {
					return $name . ' (' . $locale . ')';
				}
			}
			return $locale;
		}

		/**
		 * Get a product as text lines for the AI: name, brand, SKU, GTIN, categories, attributes and the main shop link
		 * without tracking parameters. No price, no customer or order data.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product  The product (false: a new product).
		 * @param array            $override `name` and `main_url` as typed on the screen.
		 *
		 * @return array Label => value.
		 */
		public function product_context( $product, $override = array() ) {
			$lines = array();
			$name  = ( isset( $override['name'] ) && '' !== trim( (string) $override['name'] ) ? (string) $override['name'] : ( $product ? $product->get_name( 'edit' ) : '' ) );

			$lines['Product'] = $this->line( $name );
			if ( $product ) {
				$brands = ( taxonomy_exists( 'product_brand' ) ? wp_get_post_terms( $product->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array() );
				if ( ! is_wp_error( $brands ) && ! empty( $brands ) ) {
					$lines['Brand'] = $this->line( implode( ', ', $brands ) );
				}
				if ( '' !== (string) $product->get_sku( 'edit' ) ) {
					$lines['SKU'] = $this->line( $product->get_sku( 'edit' ) );
				}
				if ( is_callable( array( $product, 'get_global_unique_id' ) ) && '' !== (string) $product->get_global_unique_id( 'edit' ) ) {
					$lines['GTIN'] = $this->line( $product->get_global_unique_id( 'edit' ) );
				}
				$cats = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
				if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
					$lines['Categories'] = $this->line( implode( ', ', array_slice( $cats, 0, 5 ) ) );
				}
				$attrs = array();
				foreach ( $product->get_attributes() as $attribute ) {
					if ( ! is_a( $attribute, 'WC_Product_Attribute' ) || count( $attrs ) >= 10 ) {
						continue;
					}
					$values = ( $attribute->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) ) : $attribute->get_options() );
					$values = array_slice( array_map( 'strval', (array) $values ), 0, 8 );
					if ( ! empty( $values ) ) {
						$attrs[] = wc_attribute_label( $attribute->get_name(), $product ) . ': ' . implode( ', ', $values );
						if ( ! isset( $lines['Brand'] ) && preg_match( '/^(pa_)?brand$/i', $attribute->get_name() ) ) {
							$lines['Brand'] = $this->line( implode( ', ', $values ) );
						}
					}
				}
				if ( ! empty( $attrs ) ) {
					$lines['Attributes'] = $this->line( implode( '; ', $attrs ) );
				}
			}
			$main = ( isset( $override['main_url'] ) ? (string) $override['main_url'] : ( $product && is_callable( array( $product, 'get_product_url' ) ) ? (string) $product->get_product_url( 'edit' ) : '' ) );
			$main = $this->clean_link( $main );
			if ( '' !== $main ) {
				$lines['Main shop link'] = $main;
			}
			return array_filter( $lines, 'strlen' );
		}

		/**
		 * Get one line of text: no tags, no line breaks, at most 300 characters.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $text Text.
		 *
		 * @return string
		 */
		public function line( $text ) {
			$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
			return ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 ) );
		}

		/**
		 * Lines as text.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $lines Label => value.
		 *
		 * @return string
		 */
		public function lines( $lines ) {
			$out = array();
			foreach ( $lines as $label => $value ) {
				$out[] = $label . ': ' . $value;
			}
			return implode( "\n", $out );
		}

		/**
		 * Clean AI text: no tags, no long dashes, no line breaks (unless kept).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param mixed $text       AI text.
		 * @param bool  $paragraphs Keep paragraphs.
		 * @param int   $max        Characters at most.
		 *
		 * @return string
		 */
		public function clean_text( $text, $paragraphs = false, $max = 300 ) {
			$text = wp_strip_all_tags( (string) ( is_scalar( $text ) ? $text : '' ) );
			$text = str_replace( array( " \u{2014} ", " \u{2013} ", "\u{2014}", "\u{2013}" ), array( ', ', ', ', ', ', '-' ), $text );
			if ( $paragraphs ) {
				$text = preg_replace( "/[ \t]+/u", ' ', str_replace( "\r", '', $text ) );
				$text = trim( (string) preg_replace( "/\n{3,}/", "\n\n", (string) $text ) );
			} else {
				$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
			}
			return ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max ) );
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * A1: Find shops.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the Find shops tool.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public function find_shops_tool() {
			return array(
				'name'         => 'suggest_shops',
				'description'  => 'Report the shops found for the product. Call it once, after searching, with an empty list when nothing fits.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'shops' => array(
							'type'     => 'array',
							'maxItems' => self::MAX_SHOPS,
							'items'    => array(
								'type'       => 'object',
								'properties' => array(
									'shop'     => array(
										'type'        => 'string',
										'description' => 'The shop name as the shop spells it.',
									),
									'url'      => array(
										'type'        => 'string',
										'description' => 'The https link to this exact product at the shop, from a search result.',
									),
									'price'    => array(
										'type'        => 'string',
										'description' => 'The price seen in the result, digits with a dot for decimals, or empty. Always empty for Amazon.',
									),
									'currency' => array(
										'type'        => 'string',
										'description' => 'ISO 4217 code of that price, or empty.',
									),
									'why'      => array(
										'type'        => 'string',
										'description' => 'One short sentence: why it is the same product.',
									),
								),
								'required'   => array( 'shop', 'url', 'why' ),
							),
						),
					),
					'required'   => array( 'shops' ),
				),
			);
		}

		/**
		 * Get the Find shops request body.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param array            $args    `name`, `main_url` and `urls` as typed on the screen.
		 *
		 * @return array
		 */
		public function find_shops_body( $product, $args = array() ) {
			$store   = $this->store_context();
			$listed  = array();
			foreach ( $this->listed_links( $product, $args ) as $url ) {
				$listed[] = $this->clean_link( $url );
			}
			$system  = 'You find other online shops that sell one exact product, for the affiliate store "' . $store['name'] . '"' .
				( '' !== $store['country'] ? ' in ' . $store['country'] : '' ) . '. ' .
				'Use the web_search tool, at most ' . self::SEARCHES . ' searches. Suggest only shops that sell this exact product: the same brand, model and variant words. ' .
				'Never suggest this store, a marketplace or shop search page, a category page, or a shop that is already listed. ' .
				'Every shop must come from a search result you saw, with the link to the product page from that result. ' .
				'Shops in ' . ( '' !== $store['country'] ? $store['country'] : 'the store country' ) . ' and nearby come first. ' .
				'Give a price only as seen in a result; never give a price for Amazon. Do not invent shops, links or prices. ' .
				'When you are done, call the suggest_shops tool exactly once, with an empty list when nothing fits. Do not answer in plain text.';
			$user    = $this->lines( $this->product_context( $product, $args ) ) .
				( ! empty( $listed ) ? "\nShops already listed: " . implode( ' , ', array_unique( array_filter( $listed ) ) ) : '' ) .
				"\nStore language: " . $store['language'] . "\nStore country: " . $store['country'];
			$search  = array(
				'type'     => 'web_search_20250305',
				'name'     => 'web_search',
				'max_uses' => self::SEARCHES,
			);
			if ( preg_match( '/^[A-Z]{2}$/', $store['country'] ) ) {
				$search['user_location'] = array(
					'type'    => 'approximate',
					'country' => $store['country'],
				);
			}
			return $this->body( $system, $user, $this->find_shops_tool(), array( $search ), 1200 );
		}

		/**
		 * Get the links a product already lists: the main shop and the other shops (as typed on the screen, else stored).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param array            $args    `main_url` and `urls` as typed on the screen.
		 *
		 * @return array
		 */
		public function listed_links( $product, $args = array() ) {
			$links = array();
			if ( isset( $args['main_url'] ) ) {
				$links[] = (string) $args['main_url'];
			} elseif ( $product && is_callable( array( $product, 'get_product_url' ) ) ) {
				$links[] = (string) $product->get_product_url( 'edit' );
			}
			if ( isset( $args['urls'] ) && is_array( $args['urls'] ) ) {
				foreach ( $args['urls'] as $url ) {
					$links[] = ( is_scalar( $url ) ? (string) $url : '' );
				}
			} elseif ( $product ) {
				foreach ( Alg_WC_AEP_Shops::get_rows( $product, 'edit' ) as $row ) {
					$links[] = $row['url'];
				}
			}
			return array_values( array_filter( array_map( 'trim', $links ), 'strlen' ) );
		}

		/**
		 * Find shops for a product. Nothing is saved: the result is a list of suggestions.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param array            $args    `name`, `main_url` and `urls` as typed on the screen.
		 *
		 * @return array|WP_Error `shops` (each `shop`, `url`, `price`, `currency`, `checked`, `why`, `amazon`, `saved`),
		 *                        `left_out`, `searches`, `credits`, `balance`, `request_id`.
		 */
		public function find_shops( $product, $args = array() ) {
			$r = $this->complete( 'find-shops', $this->find_shops_body( $product, $args ), array( 'product_id' => ( $product ? $product->get_id() : 0 ) ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$input = $this->tool_input( $r['message'], 'suggest_shops' );
			if ( null === $input || ! isset( $input['shops'] ) || ! is_array( $input['shops'] ) ) {
				return $this->fail( $r, ( null === $input ? 'no_tool' : 'bad_input' ), __( 'The search did not finish.', 'external-products-currency-for-woocommerce' ) );
			}

			$seen = array();
			foreach ( $this->listed_links( $product, $args ) as $url ) {
				$seen[ alg_wc_aep_get_shop_domain( $url ) ] = true;
			}
			$shops    = array();
			$left_out = 0;
			$today    = wp_date( 'Y-m-d' );
			foreach ( $input['shops'] as $raw ) {
				if ( ! is_array( $raw ) ) {
					continue;
				}
				$url    = $this->check_link( isset( $raw['url'] ) ? $raw['url'] : '' );
				$domain = ( is_wp_error( $url ) ? '' : alg_wc_aep_get_shop_domain( $url ) );
				if ( is_wp_error( $url ) || isset( $seen[ $domain ] ) || count( $shops ) >= self::MAX_SHOPS ) {
					++$left_out;
					continue;
				}
				$seen[ $domain ] = true;
				$amazon          = Alg_WC_AEP_Shops::is_amazon_url( $url );
				$price           = ( $amazon ? '' : Alg_WC_AEP_Shops::clean_price( $this->clean_text( isset( $raw['price'] ) ? $raw['price'] : '', false, 30 ) ) );
				$currency        = ( '' !== $price ? Alg_WC_AEP_Shops::clean_currency( isset( $raw['currency'] ) && is_scalar( $raw['currency'] ) ? $raw['currency'] : '' ) : '' );
				$saved           = Alg_WC_AEP_Saved_Shops::get_shop( $url );
				$name            = $this->clean_text( isset( $raw['shop'] ) ? $raw['shop'] : '', false, 80 );
				$shops[]         = array(
					'shop'     => ( '' !== $name ? $name : ( $saved ? $saved['name'] : $domain ) ),
					'url'      => $url,
					'price'    => $price,
					'currency' => $currency,
					'checked'  => ( '' !== $price ? $today : '' ),
					'why'      => $this->clean_text( isset( $raw['why'] ) ? $raw['why'] : '', false, 240 ),
					'amazon'   => $amazon,
					'saved'    => ( $saved ? $saved['name'] : '' ),
				);
			}
			return array(
				'shops'      => $shops,
				'left_out'   => $left_out,
				'searches'   => $this->searches( $r['message'] ),
				'credits'    => $r['credits'],
				'balance'    => $r['balance'],
				'request_id' => $r['request_id'],
			);
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * A2: Write product text.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the Write product text tool.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public function product_text_tool() {
			$list = array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			);
			return array(
				'name'         => 'write_product_text',
				'description'  => 'Return the product text. Call it once.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'short_description' => array(
							'type'        => 'string',
							'description' => 'Two to four sentences, plain text, in the store language.',
						),
						'pros_heading'      => array(
							'type'        => 'string',
							'description' => 'The word "Pros" in the store language.',
						),
						'pros'              => $list,
						'cons_heading'      => array(
							'type'        => 'string',
							'description' => 'The word "Cons" in the store language.',
						),
						'cons'              => $list,
						'specs_heading'     => array(
							'type'        => 'string',
							'description' => 'The words "Key specs" in the store language.',
						),
						'specs'             => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'name'  => array( 'type' => 'string' ),
									'value' => array( 'type' => 'string' ),
								),
								'required'   => array( 'name', 'value' ),
							),
						),
						'page_read'         => array(
							'type'        => 'boolean',
							'description' => 'True when the partner page was read and used.',
						),
					),
					'required'   => array( 'short_description', 'pros', 'cons', 'page_read' ),
				),
			);
		}

		/**
		 * Get the Write product text request body.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param array            $args    `notes`, `read_page`, `name`, `main_url`.
		 *
		 * @return array
		 */
		public function product_text_body( $product, $args = array() ) {
			$store   = $this->store_context();
			$context = $this->product_context( $product, $args );
			$read    = ( ! empty( $args['read_page'] ) && isset( $context['Main shop link'] ) );
			$notes   = $this->clean_text( isset( $args['notes'] ) ? $args['notes'] : '', true, 2000 );
			$system  = 'You write product text for the affiliate store "' . $store['name'] . '", in ' . $store['language'] . '. ' .
				'Use only facts from the merchant notes' . ( $read ? ' and the partner page' : '' ) . '. ' .
				'Never invent specs, materials, certifications, awards, prices, shipping or stock promises. No "best" or other superlatives the notes do not make. ' .
				( $read ? 'Read the main shop link with the web_fetch tool once. Do not copy sentences from that page: rewrite them. If the page cannot be read, write from the notes only and set page_read to false. ' : 'Write from the notes only and set page_read to false. ' ) .
				'Plain text, no markdown, no long dashes. ' .
				'When you are done, call the write_product_text tool exactly once. Do not answer in plain text.';
			$user    = $this->lines( $context ) . "\nMerchant notes:\n" . ( '' !== $notes ? $notes : '(none)' );
			$web     = array();
			if ( $read ) {
				$web[] = array(
					'type'               => 'web_fetch_20250910',
					'name'               => 'web_fetch',
					'max_uses'           => 1,
					'max_content_tokens' => 6000,
				);
			}
			return $this->body( $system, $user, $this->product_text_tool(), $web, 1500 );
		}

		/**
		 * Write the product text. Nothing is saved: the result is a draft.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param array            $args    `notes`, `read_page`, `name`, `main_url`.
		 *
		 * @return array|WP_Error `short`, `pros`, `cons`, `specs`, the headings, `page_read`, `note`, `credits`, `balance`.
		 */
		public function write_text( $product, $args = array() ) {
			$body = $this->product_text_body( $product, $args );
			$read = ( count( $body['tools'] ) > 1 );
			$r    = $this->complete( 'product-text', $body, array( 'product_id' => ( $product ? $product->get_id() : 0 ) ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$input = $this->tool_input( $r['message'], 'write_product_text' );
			if ( null === $input ) {
				return $this->fail( $r, 'no_tool' );
			}
			$items = function ( $key ) use ( $input ) {
				$res = array();
				foreach ( (array) ( isset( $input[ $key ] ) ? $input[ $key ] : array() ) as $item ) {
					$item = $this->clean_text( $item, false, 200 );
					if ( '' !== $item && count( $res ) < 8 ) {
						$res[] = $item;
					}
				}
				return $res;
			};
			$specs = array();
			foreach ( (array) ( isset( $input['specs'] ) ? $input['specs'] : array() ) as $spec ) {
				if ( is_array( $spec ) && count( $specs ) < 10 ) {
					$name  = $this->clean_text( isset( $spec['name'] ) ? $spec['name'] : '', false, 60 );
					$value = $this->clean_text( isset( $spec['value'] ) ? $spec['value'] : '', false, 120 );
					if ( '' !== $name && '' !== $value ) {
						$specs[] = $name . ': ' . $value;
					}
				}
			}
			$short = $this->clean_text( isset( $input['short_description'] ) ? $input['short_description'] : '', true, 1200 );
			$pros  = $items( 'pros' );
			$cons  = $items( 'cons' );
			if ( '' === $short && empty( $pros ) && empty( $cons ) ) {
				return $this->fail( $r, 'empty' );
			}
			$page_read = ( $read && ! empty( $input['page_read'] ) && ! $this->fetch_failed( $r['message'] ) );
			$heading   = function ( $key, $fallback ) use ( $input ) {
				$text = $this->clean_text( isset( $input[ $key ] ) ? $input[ $key ] : '', false, 40 );
				return ( '' !== $text ? $text : $fallback );
			};
			return array(
				'short'         => $short,
				'pros_heading'  => $heading( 'pros_heading', __( 'Pros', 'external-products-currency-for-woocommerce' ) ),
				'pros'          => $pros,
				'cons_heading'  => $heading( 'cons_heading', __( 'Cons', 'external-products-currency-for-woocommerce' ) ),
				'cons'          => $cons,
				'specs_heading' => $heading( 'specs_heading', __( 'Key specs', 'external-products-currency-for-woocommerce' ) ),
				'specs'         => $specs,
				'page_read'     => $page_read,
				'note'          => ( $read && ! $page_read ? __( 'The partner page could not be read, so the text uses only your notes.', 'external-products-currency-for-woocommerce' ) : '' ),
				'credits'       => $r['credits'],
				'balance'       => $r['balance'],
				'request_id'    => $r['request_id'],
			);
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * A3: Name shops.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the Name shops tool.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public function name_shops_tool() {
			return array(
				'name'         => 'name_shops',
				'description'  => 'Return a shop name and a button text for each row.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'names' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'index'       => array( 'type' => 'integer' ),
									'shop'        => array( 'type' => 'string' ),
									'button_text' => array( 'type' => 'string' ),
								),
								'required'   => array( 'index', 'shop', 'button_text' ),
							),
						),
					),
					'required'   => array( 'names' ),
				),
			);
		}

		/**
		 * Get rows that need a name or a button text, ready to send: index, clean link, shop, button text.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $rows Rows (each `url`, `shop`, `button_text`, and `index` or their position).
		 *
		 * @return array Index => row.
		 */
		public function rows_to_name( $rows ) {
			$res = array();
			foreach ( array_values( (array) $rows ) as $i => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$url = Alg_WC_AEP_Shops::clean_url( isset( $row['url'] ) && is_scalar( $row['url'] ) ? $row['url'] : '' );
				if ( '' === $url ) {
					continue;
				}
				$shop   = Alg_WC_AEP_Shops::clean_text( isset( $row['shop'] ) && is_scalar( $row['shop'] ) ? $row['shop'] : '' );
				$button = Alg_WC_AEP_Shops::clean_text( isset( $row['button_text'] ) && is_scalar( $row['button_text'] ) ? $row['button_text'] : '' );
				if ( '' !== $shop && '' !== $button ) {
					continue;
				}
				$index         = ( isset( $row['index'] ) && is_numeric( $row['index'] ) ? (int) $row['index'] : $i );
				$res[ $index ] = array(
					'index'       => $index,
					'url'         => $url,
					'shop'        => $shop,
					'button_text' => $button,
				);
				if ( count( $res ) >= self::NAME_BATCH ) {
					break;
				}
			}
			return $res;
		}

		/**
		 * Get examples of the merchant's own shop names and button texts (saved shops first), so the AI follows them.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $rows Rows of the product.
		 *
		 * @return array
		 */
		public function name_examples( $rows = array() ) {
			$res = array();
			foreach ( Alg_WC_AEP_Saved_Shops::get_shops() as $shop ) {
				if ( '' !== $shop['button_text'] ) {
					$res[] = $shop['name'] . ' => ' . $shop['button_text'];
				}
			}
			foreach ( (array) $rows as $row ) {
				if ( is_array( $row ) && ! empty( $row['shop'] ) && ! empty( $row['button_text'] ) && is_scalar( $row['shop'] ) && is_scalar( $row['button_text'] ) ) {
					$res[] = $this->line( $row['shop'] ) . ' => ' . $this->line( $row['button_text'] );
				}
			}
			return array_slice( array_values( array_unique( $res ) ), 0, 5 );
		}

		/**
		 * Get the Name shops request body.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $todo     Rows to name (see `rows_to_name()`).
		 * @param array $examples Examples (see `name_examples()`).
		 *
		 * @return array
		 */
		public function name_shops_body( $todo, $examples = array() ) {
			$store  = $this->store_context();
			$system = 'You name partner shops for the affiliate store "' . $store['name'] . '", in ' . $store['language'] . '. ' .
				'For each row give the shop\'s own spelling of its name from the link\'s domain ("PeakGear UK", not "uk.peakgear.example.test") and a short button text. ' .
				'Button text follows the store\'s pattern: "Buy at {shop}" in the store language, or the pattern of the examples. ' .
				'Keep a name or button text the row already has. No long dashes. Call the name_shops tool once with every row.';
			$lines  = array();
			foreach ( $todo as $row ) {
				$lines[] = $row['index'] . ' | ' . $this->clean_link( $row['url'] ) . ' | name: ' . ( '' !== $row['shop'] ? $row['shop'] : '-' ) . ' | button: ' . ( '' !== $row['button_text'] ? $row['button_text'] : '-' );
			}
			$user = "Rows (index | link | name | button):\n" . implode( "\n", $lines ) .
				( ! empty( $examples ) ? "\nExamples from this store (name => button):\n" . implode( "\n", $examples ) : '' ) .
				"\nStore language: " . $store['language'];
			return $this->body( $system, $user, $this->name_shops_tool(), array(), 800 );
		}

		/**
		 * Name shops: a shop name and a button text for each row that has neither. Nothing is saved.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $rows       Rows (each `index`, `url`, `shop`, `button_text`).
		 * @param int   $product_id Product ID (0 for several products).
		 *
		 * @return array|WP_Error `names` (index => `shop`, `button_text`, only for empty fields), `credits`, `balance`.
		 */
		public function name_shops( $rows, $product_id = 0 ) {
			$todo = $this->rows_to_name( $rows );
			if ( empty( $todo ) ) {
				return new WP_Error( 'alg_wc_aep_ai_nothing', __( 'Every shop already has a name and a button text.', 'external-products-currency-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$r = $this->complete( 'name-shops', $this->name_shops_body( $todo, $this->name_examples( $rows ) ), array( 'product_id' => (int) $product_id ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$input = $this->tool_input( $r['message'], 'name_shops' );
			if ( null === $input || ! isset( $input['names'] ) || ! is_array( $input['names'] ) ) {
				return $this->fail( $r, ( null === $input ? 'no_tool' : 'bad_input' ) );
			}
			$names = array();
			foreach ( $input['names'] as $raw ) {
				if ( ! is_array( $raw ) || ! isset( $raw['index'] ) || ! is_numeric( $raw['index'] ) || ! isset( $todo[ (int) $raw['index'] ] ) ) {
					continue;
				}
				$row    = $todo[ (int) $raw['index'] ];
				$shop   = Alg_WC_AEP_Shops::clean_text( $this->clean_text( isset( $raw['shop'] ) ? $raw['shop'] : '', false, 80 ) );
				$button = Alg_WC_AEP_Shops::clean_text( $this->clean_text( isset( $raw['button_text'] ) ? $raw['button_text'] : '', false, 80 ) );
				$res    = array();
				if ( '' === $row['shop'] && '' !== $shop ) {
					$res['shop'] = $shop;
				}
				if ( '' === $row['button_text'] && '' !== $button ) {
					$res['button_text'] = $button;
				}
				if ( ! empty( $res ) ) {
					$res['url']                       = $row['url'];
					$names[ (int) $raw['index'] ]     = $res;
				}
			}
			if ( empty( $names ) ) {
				return $this->fail( $r, 'empty' );
			}
			return array(
				'names'      => $names,
				'credits'    => $r['credits'],
				'balance'    => $r['balance'],
				'request_id' => $r['request_id'],
			);
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * A4: Paid link note.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Does any product link to Amazon.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function has_amazon_links() {
			foreach ( Alg_WC_AEP_Saved_Shops::get_product_links() as $product ) {
				foreach ( $product['links'] as $link ) {
					if ( Alg_WC_AEP_Shops::is_amazon_url( $link['url'] ) ) {
						return true;
					}
				}
			}
			return false;
		}

		/**
		 * Get the paid link note request body.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param bool $amazon The store links to Amazon.
		 *
		 * @return array
		 */
		public function link_note_body( $amazon ) {
			$store  = $this->store_context();
			$system = 'You write the short paid link note shown next to affiliate links in the store "' . $store['name'] . '", in ' . $store['language'] . '. ' .
				'Give 2 or 3 plain, short choices (one line each, at most 120 characters), such as "Paid links: we may earn a commission when you buy through them." ' .
				'Never claim the text is legally sufficient. No long dashes. ' .
				( $amazon ? 'The store links to Amazon: one choice must also include the Amazon Associates statement "As an Amazon Associate I earn from qualifying purchases." in the store language. ' : '' ) .
				'Call the paid_link_notes tool once.';
			$user   = 'Store country: ' . $store['country'] . "\nStore language: " . $store['language'] . "\nLinks to Amazon: " . ( $amazon ? 'yes' : 'no' );
			$tool   = array(
				'name'         => 'paid_link_notes',
				'description'  => 'Return the choices.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'notes' => array(
							'type'     => 'array',
							'minItems' => 2,
							'maxItems' => 3,
							'items'    => array( 'type' => 'string' ),
						),
					),
					'required'   => array( 'notes' ),
				),
			);
			return $this->body( $system, $user, $tool, array(), 300 );
		}

		/**
		 * Write the paid link note: 2 or 3 choices. Nothing is saved.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array|WP_Error `notes`, `amazon`, `credits`, `balance`.
		 */
		public function link_note() {
			$amazon = $this->has_amazon_links();
			$r      = $this->complete( 'link-note', $this->link_note_body( $amazon ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$input = $this->tool_input( $r['message'], 'paid_link_notes' );
			if ( null === $input ) {
				return $this->fail( $r, 'no_tool' );
			}
			$notes = array();
			foreach ( (array) ( isset( $input['notes'] ) ? $input['notes'] : array() ) as $note ) {
				$note = $this->clean_text( $note, false, 240 );
				if ( '' !== $note && ! in_array( $note, $notes, true ) && count( $notes ) < 3 ) {
					$notes[] = $note;
				}
			}
			if ( empty( $notes ) ) {
				return $this->fail( $r, 'empty' );
			}
			if ( $amazon && ! preg_grep( '/amazon/i', $notes ) ) {
				$choices = alg_wc_aep_get_paid_note_choices();
				$notes[] = $notes[0] . ' ' . $choices['amazon']['text'];
			}
			return array(
				'notes'      => $notes,
				'amazon'     => $amazon,
				'credits'    => $r['credits'],
				'balance'    => $r['balance'],
				'request_id' => $r['request_id'],
			);
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * REST.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Register the REST routes.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function register_routes() {
			$product = array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 0,
			);
			register_rest_route(
				self::NS,
				'/ai/find-shops',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_find_shops' ),
					'permission_callback' => array( $this, 'rest_can_edit' ),
					'args'                => array( 'product_id' => $product ),
				)
			);
			register_rest_route(
				self::NS,
				'/ai/product-text',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_product_text' ),
					'permission_callback' => array( $this, 'rest_can_edit' ),
					'args'                => array( 'product_id' => $product ),
				)
			);
			register_rest_route(
				self::NS,
				'/ai/name-shops',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_name_shops' ),
					'permission_callback' => array( $this, 'rest_can_edit' ),
					'args'                => array( 'product_id' => $product ),
				)
			);
			register_rest_route(
				self::NS,
				'/ai/link-note',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_link_note' ),
					'permission_callback' => array( $this, 'rest_can_manage' ),
				)
			);
			$this->bulk->register_routes();
		}

		/**
		 * Is the REST nonce of an admin screen valid.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request.
		 *
		 * @return bool
		 */
		public function rest_nonce_ok( $request ) {
			return ( false !== wp_verify_nonce( (string) $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) );
		}

		/**
		 * Permission for A1 to A3: the REST nonce, `edit_products` and the right to edit this product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request.
		 *
		 * @return bool
		 */
		public function rest_can_edit( $request ) {
			$id = (int) $request->get_param( 'product_id' );
			return (
				$this->rest_nonce_ok( $request ) &&
				current_user_can( 'edit_products' ) &&
				( 0 === $id || ( 'product' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) )
			);
		}

		/**
		 * Permission for A4 and bulk runs: the REST nonce and `manage_woocommerce`.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request.
		 *
		 * @return bool
		 */
		public function rest_can_manage( $request ) {
			return ( $this->rest_nonce_ok( $request ) && current_user_can( 'manage_woocommerce' ) );
		}

		/**
		 * Get an error as a REST response: code, message, link, label, retry, refunded.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_Error $error Error.
		 *
		 * @return WP_REST_Response
		 */
		public function rest_error( $error ) {
			$data = (array) $error->get_error_data();
			return new WP_REST_Response(
				array(
					'code'     => $error->get_error_code(),
					'message'  => $error->get_error_message(),
					'link'     => ( ! empty( $data['link'] ) ? esc_url_raw( $data['link'] ) : '' ),
					'label'    => ( isset( $data['label'] ) ? (string) $data['label'] : '' ),
					'retry'    => ! empty( $data['retry'] ),
					'refunded' => (int) ( isset( $data['refunded'] ) ? $data['refunded'] : 0 ),
				),
				( isset( $data['status'] ) ? (int) $data['status'] : 400 )
			);
		}

		/**
		 * Get the credits part of an answer: what it used and what is left.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $result A job result.
		 *
		 * @return array `credits`, `credits_text` ("Used 12 credits."), `balance`, `balance_text` ("88 credits").
		 */
		public function charge_info( $result ) {
			$credits = ( isset( $result['credits'] ) ? $result['credits'] : null );
			$balance = ( isset( $result['balance'] ) ? $result['balance'] : null );
			return array(
				'credits'      => $credits,
				'credits_text' => ( null === $credits || ! $this->uses_credits() ? '' : sprintf(
					/* translators: %s: Number of credits. */
					_n( 'Used %s credit.', 'Used %s credits.', (int) $credits, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( (int) $credits )
				) ),
				'balance'      => $balance,
				'balance_text' => ( $this->uses_credits() ? $this->credits_text( $balance ) : '' ),
			);
		}

		/**
		 * Get the product of a request (false for a new product without an ID).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request.
		 *
		 * @return WC_Product|false
		 */
		public function request_product( $request ) {
			$id = (int) $request->get_param( 'product_id' );
			return ( $id > 0 ? wc_get_product( $id ) : false );
		}

		/**
		 * Get a string parameter.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request.
		 * @param string          $key     Key.
		 *
		 * @return string
		 */
		public function param( $request, $key ) {
			$value = $request->get_param( $key );
			return ( is_scalar( $value ) ? (string) $value : '' );
		}

		/**
		 * REST: Find shops for a product (A1).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request: product_id, name, main_url, urls (array of links).
		 *
		 * @return WP_REST_Response
		 */
		public function rest_find_shops( $request ) {
			if ( ! $this->ready() ) {
				return $this->rest_error( $this->not_connected() );
			}
			$urls = $request->get_param( 'urls' );
			$args = array(
				'name'     => sanitize_text_field( $this->param( $request, 'name' ) ),
				'main_url' => esc_url_raw( $this->param( $request, 'main_url' ) ),
				'urls'     => array_map( 'esc_url_raw', array_filter( (array) ( is_array( $urls ) ? $urls : array() ), 'is_scalar' ) ),
			);
			$res  = $this->find_shops( $this->request_product( $request ), $args );
			if ( is_wp_error( $res ) ) {
				return $this->rest_error( $res );
			}
			$count = count( $res['shops'] );
			if ( 0 === $count ) {
				$message = __( 'No other shop that sells this exact product was found.', 'external-products-currency-for-woocommerce' );
			} else {
				$message = sprintf(
					/* translators: %s: Number of shops. */
					_n( '%s shop found. It is not saved until you add it and update the product.', '%s shops found. They are not saved until you add them and update the product.', $count, 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $count )
				);
			}
			if ( $res['left_out'] > 0 ) {
				$message .= ' ' . sprintf(
					/* translators: %s: Number of links. */
					_n( '%s link was left out: not a product page on https, or a shop that is already listed.', '%s links were left out: not product pages on https, or shops that are already listed.', $res['left_out'], 'external-products-currency-for-woocommerce' ),
					number_format_i18n( $res['left_out'] )
				);
			}
			return new WP_REST_Response(
				array(
					'shops'    => $res['shops'],
					'left_out' => $res['left_out'],
					'searches' => $res['searches'],
					'message'  => $message,
				) + $this->charge_info( $res )
			);
		}

		/**
		 * REST: Write product text (A2).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request: product_id, notes, read_page (boolean), name, main_url.
		 *
		 * @return WP_REST_Response
		 */
		public function rest_product_text( $request ) {
			if ( ! $this->ready() ) {
				return $this->rest_error( $this->not_connected() );
			}
			$read = $request->get_param( 'read_page' );
			$args = array(
				'notes'     => sanitize_textarea_field( $this->param( $request, 'notes' ) ),
				'read_page' => ( true === $read || 1 === $read || in_array( $this->param( $request, 'read_page' ), array( '1', 'true', 'yes' ), true ) ),
				'name'      => sanitize_text_field( $this->param( $request, 'name' ) ),
			);
			if ( null !== $request->get_param( 'main_url' ) ) {
				$args['main_url'] = esc_url_raw( $this->param( $request, 'main_url' ) );
			}
			$res = $this->write_text( $this->request_product( $request ), $args );
			if ( is_wp_error( $res ) ) {
				return $this->rest_error( $res );
			}
			unset( $res['request_id'] );
			return new WP_REST_Response( $res + $this->charge_info( $res ) );
		}

		/**
		 * REST: Name shops of a product (A3).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_REST_Request $request Request: product_id, rows (each index, url, shop, button_text).
		 *
		 * @return WP_REST_Response
		 */
		public function rest_name_shops( $request ) {
			if ( ! $this->ready() ) {
				return $this->rest_error( $this->not_connected() );
			}
			$rows = $request->get_param( 'rows' );
			$res  = $this->name_shops( ( is_array( $rows ) ? $rows : array() ), (int) $request->get_param( 'product_id' ) );
			if ( is_wp_error( $res ) ) {
				return $this->rest_error( $res );
			}
			$names = array();
			foreach ( $res['names'] as $index => $name ) {
				$names[] = array( 'index' => $index ) + $name;
			}
			return new WP_REST_Response(
				array(
					'names'   => $names,
					'message' => sprintf(
						/* translators: %s: Number of shops. */
						_n( '%s shop named. Check it, then update the product.', '%s shops named. Check them, then update the product.', count( $names ), 'external-products-currency-for-woocommerce' ),
						number_format_i18n( count( $names ) )
					),
				) + $this->charge_info( $res )
			);
		}

		/**
		 * REST: Write the paid link note (A4).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return WP_REST_Response
		 */
		public function rest_link_note() {
			if ( ! $this->ready() ) {
				return $this->rest_error( $this->not_connected() );
			}
			$res = $this->link_note();
			if ( is_wp_error( $res ) ) {
				return $this->rest_error( $res );
			}
			unset( $res['request_id'] );
			return new WP_REST_Response( $res + $this->charge_info( $res ) );
		}
	}

endif;

return Alg_WC_AEP_AI::instance();

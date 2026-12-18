<?php
/**
 * WooCommerce Davipay Gateway
 *
 * @package WooCommerce Davipay Gateway
 *
 * Plugin Name: WooCommerce Davipay Gateway
 * Description: Plugin Davipay Gateway for WooCommerce.
 * Version: 9.0.2
 * Author: Davipay
 * Author URI: https://www.davipay.com/
 * Requires at least: 5.5
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * WC requires at least: 8.4.0
 * WC tested up to: 11.3
 * Text Domain: woo-epayco-gateway
 * Domain Path: /languages/
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 */

define( 'EPAYCO_WOOCOMMERCE_VERSION', '9.0.2' );
define( 'EPAYCO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
if ( ! defined( 'EPAYCO_PLUGIN_PATH' ) ) {
	define( 'EPAYCO_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'EPAYCO_PLUGIN_DATA_URL' ) ) {
	define( 'EPAYCO_PLUGIN_DATA_URL', EPAYCO_PLUGIN_URL . 'includes/data/' );
}
if ( ! defined( 'EPAYCO_PLUGIN_CLASS_PATH' ) ) {
	define( 'EPAYCO_PLUGIN_CLASS_PATH', EPAYCO_PLUGIN_PATH . 'classes/' );
}

if ( ! defined( 'DAVIPAY_ROUTE_IMAGES_S3' ) ) {
    define( 'DAVIPAY_ROUTE_IMAGES_S3', 'http://multimedia.epayco.io/plugins-sdks/' );
}
if ( ! defined( 'CMS_ROUTE_IMAGES_S3' ) ) {
    define( 'CMS_ROUTE_IMAGES_S3', 'https://eks-cms-backend-platforms-service.epayco.io/imagenes/' );
}



add_action( 'plugins_loaded', 'woocommerce_gateway_epayco_init', 11 );

add_action( 'before_woocommerce_init',
	function() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * epayco hook
 *
 * @param string $hook page hook.
 */
function epayco_styles_css( $hook ) {

    if ( 'woocommerce_page_wc-settings' == $hook ) {
        wp_register_style( 'aboutEpayco', EPAYCO_PLUGIN_URL . 'assets/css/epayco-css.css', array(), '1.2.0' );
        wp_enqueue_style( 'aboutEpayco' );
        wp_register_script('aboutEpaycoJquery',  EPAYCO_PLUGIN_URL . 'assets/js/frontend/admin.js', array('jquery'), '7.0.0', null);
        wp_enqueue_script('aboutEpaycoJquery');
    }
}
add_action( 'admin_enqueue_scripts', 'epayco_styles_css' );

/**
 * Epayco init.
 */
function woocommerce_gateway_epayco_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}
	/**
	 * Localisation
	 */
	load_plugin_textdomain( 'woo-epayco-gateway', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );


	/**
	 * Epayco add method.
	 *
	 * @param array $methods all WooCommerce methods.
	 */
	function woocommerce_add_gateway_epayco_gateway( $methods ) {
		$methods[] = 'WC_Gateway_Epayco';
		return $methods;
	}
	add_filter( 'woocommerce_payment_gateways', 'woocommerce_add_gateway_epayco_gateway' );


	function plugin_abspath_epayco() {
		return trailingslashit( plugin_dir_path( __FILE__ ) );
	}

	function plugin_url_epayco() {
		return untrailingslashit( plugins_url( '/', __FILE__ ) );
	}

	require_once EPAYCO_PLUGIN_CLASS_PATH . 'class-wc-gateway-epayco.php';

}

function woocommerce_gateway_epayco_block_support() {
	if ( class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		require_once 'includes/blocks/wc-gateway-epayco-support.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
				$payment_method_registry->register( new WC_Gateway_Epayco_Support );
			}
		);
	}
}
add_action( 'woocommerce_blocks_loaded', 'woocommerce_gateway_epayco_block_support' );

function epayco_woocommerce_addon_settings_link( $links ) {
    $locale = determine_locale(); 
    $label = ( strpos( $locale, 'es' ) === 0 ) ? 'Configuración' : 'Settings';
    $settings_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=epayco' );
    array_push( $links, '<a href="' . esc_url( $settings_url ) . '">' . esc_html( $label ) . '</a>' );

    return $links;
}


add_filter( "plugin_action_links_".plugin_basename( __FILE__ ),'epayco_woocommerce_addon_settings_link' );
function epayco_update_db_check()
{
    require_once(dirname(__FILE__) . '/includes/blocks/EpaycoOrder.php');
    EpaycoOrder::setup();
}
add_action('plugins_loaded', 'epayco_update_db_check');
add_filter('woocommerce_can_reduce_order_stock', function ($can_reduce, $order) {
    if (!$order instanceof WC_Order || $order->get_payment_method() !== 'epayco') {
        return $can_reduce;
    }

    $settings       = get_option('woocommerce_epayco_settings', array());
    $reduce_pending = ($settings['epayco_reduce_stock_pending'] ?? null) === 'yes';

    if (!$reduce_pending && in_array($order->get_status(), array('pending', 'on-hold'), true)) {
        return false;
    }

    return $can_reduce;
}, 10, 2);
function register_epayco_order_status() {
    register_post_status( 'wc-epayco-failed', array(
        'label'                     => 'Davipay Pago Fallido',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Fallido <span class="count">(%s)</span>', 'Davipay Pago Fallido <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco_failed', array(
        'label'                     => 'Davipay Pago Fallido Prueba',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Fallido Prueba <span class="count">(%s)</span>', 'Davipay Pago Fallido Prueba <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco-cancelled', array(
        'label'                     => 'Davipay Pago Cancelado',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Cancelado <span class="count">(%s)</span>', 'Davipay Pago Cancelado <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco_cancelled', array(
        'label'                     => 'Davipay Pago Cancelado Prueba',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Cancelado Prueba <span class="count">(%s)</span>', 'Davipay Pago Cancelado Prueba <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco-on-hold', array(
        'label'                     => 'Davipay Pago Pendiente',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Pendiente <span class="count">(%s)</span>', 'Davipay Pago Pendiente <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco_on_hold', array(
        'label'                     => 'Davipay Pago Pendiente Prueba',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Pendiente Prueba <span class="count">(%s)</span>', 'Davipay Pago Pendiente Prueba <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco-processing', array(
        'label'                     => 'Davipay Procesando Pago',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Procesando Pago <span class="count">(%s)</span>', 'Davipay Procesando Pago <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco_processing', array(
        'label'                     => 'Davipay Procesando Pago Prueba',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Procesando Pago Prueba<span class="count">(%s)</span>', 'Davipay Procesando Pago Prueba<span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-processing', array(
        'label'                     => 'Procesando',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Procesando<span class="count">(%s)</span>', 'Procesando<span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-processing_test', array(
        'label'                     => 'Procesando Prueba',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Procesando Prueba<span class="count">(%s)</span>', 'Procesando Prueba<span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco-completed', array(
        'label'                     => 'Davipay Pago Completado',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Completado <span class="count">(%s)</span>', 'Davipay Pago Completado <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-epayco_completed', array(
        'label'                     => 'Davipay Pago Completado Prueba',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Davipay Pago Completado Prueba <span class="count">(%s)</span>', 'Davipay Pago Completado Prueba <span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-completed', array(
        'label'                     => 'Completado',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Completado<span class="count">(%s)</span>', 'Completado<span class="count">(%s)</span>' )
    ));

    register_post_status( 'wc-completed_test', array(
        'label'                     => 'Completado Prueba',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop( 'Completado Prueba<span class="count">(%s)</span>', 'Completado Prueba<span class="count">(%s)</span>' )
    ));
}
add_action( 'plugins_loaded', 'register_epayco_order_status' );

function epayco_order_statuses_by_core_status() {
    return array(
        'wc-cancelled'  => array(
            'wc-epayco-cancelled' => 'Davipay Pago Cancelado',
            'wc-epayco_cancelled' => 'Davipay Pago Cancelado Prueba',
        ),
        'wc-failed'     => array(
            'wc-epayco-failed' => 'Davipay Pago Fallido',
            'wc-epayco_failed' => 'Davipay Pago Fallido Prueba',
        ),
        'wc-on-hold'    => array(
            'wc-epayco-on-hold' => 'Davipay Pago Pendiente',
            'wc-epayco_on_hold' => 'Davipay Pago Pendiente Prueba',
        ),
        'wc-processing' => array(
            'wc-epayco-processing' => 'Davipay Pago Procesando',
            'wc-epayco_processing' => 'Davipay Pago Procesando Prueba',
            'wc-processing_test'   => 'Procesando Prueba',
        ),
        'wc-completed'  => array(
            'wc-epayco-completed' => 'Davipay Pago Completado',
            'wc-epayco_completed' => 'Davipay Pago Completado Prueba',
            'wc-completed_test'   => 'Completado Prueba',
        ),
    );
}

function add_epayco_to_order_statuses( $order_statuses ) {
    $epayco_statuses = epayco_order_statuses_by_core_status();
    $new_order_statuses = array();
    foreach ( $order_statuses as $key => $status ) {
        $new_order_statuses[ $key ] = $status;
        if ( isset( $epayco_statuses[ $key ] ) ) {
            $new_order_statuses = array_merge( $new_order_statuses, $epayco_statuses[ $key ] );
        }
    }
    return $new_order_statuses;
}
add_filter( 'wc_order_statuses', 'add_epayco_to_order_statuses' );

function epayco_valid_statuses_for_payment_complete( $statuses, $order ) {
    if ( ! $order instanceof WC_Order || $order->get_payment_method() !== 'epayco' ) {
        return $statuses;
    }
    return array_merge( $statuses, array( 'epayco-cancelled', 'epayco_cancelled', 'epayco-failed', 'epayco_failed' ) );
}
add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', 'epayco_valid_statuses_for_payment_complete', 10, 2 );

function styling_admin_order_list() {
    $palette = array(
        'failed'     => array( '#eba3a3', '#761919', array( 'epayco-failed', 'epayco_failed', 'epayco-cancelled', 'epayco_cancelled' ) ),
        'on_hold'    => array( '#f8dda7', '#94660c', array( 'epayco-on-hold', 'epayco_on_hold' ) ),
        'processing' => array( '#c8d7e1', '#2e4453', array( 'epayco-processing', 'epayco_processing', 'processing_test' ) ),
        'completed'  => array( '#d7f8a7', '#0c942b', array( 'epayco-completed', 'epayco_completed', 'completed_test' ) ),
    );
    echo '<style>';
    foreach ( $palette as $colors ) {
        $selectors = array_map( static function ( $status ) {
            return '.order-status.status-' . sanitize_html_class( $status );
        }, $colors[2] );
        echo esc_html( implode( ', ', $selectors ) ) . ' { background: ' . esc_html( $colors[0] ) . '; color: ' . esc_html( $colors[1] ) . '; }';
    }
    echo '</style>';
}
add_action('admin_head', 'styling_admin_order_list' );

/////////////////////////////////////////////////////////////////////
// Display as order meta
function my_field_order_meta_handler( $item_id, $values, $cart_item_key ) {
    if( isset( $values['modo'] ) ) {
        wc_add_order_item_meta( $item_id, "modo", $values['modo'] );
    }
}
add_action( 'woocommerce_new_order_item', 'my_field_order_meta_handler', 1, 3 );

// Update the user meta with field value
add_action('woocommerce_checkout_update_user_meta', 'my_custom_checkout_field_update_user_meta');
function my_custom_checkout_field_update_user_meta( $user_id ) {
    if ($user_id && $_POST['modo']) update_user_meta( $user_id, 'modo', esc_attr($_POST['modo']) );
}

// Update the order meta with field value
add_action('woocommerce_checkout_update_order_meta', 'my_custom_checkout_field_update_order_meta');
function my_custom_checkout_field_update_order_meta( $order_id ) {
    if ($_POST['modo']) update_post_meta( $order_id, 'My Field', esc_attr($_POST['modo']));
}
/**
 * Display field value on the order edit page
 */
//woocommerce_admin_order_data_after_payment_info
//woocommerce_admin_order_data_after_order_details
//woocommerce_admin_order_data_after_billing_address
//woocommerce_admin_order_data_after_shipping_address
add_action( 'woocommerce_admin_order_data_after_payment_info', 'my_custom_checkout_field_display_admin_order_meta', 10, 1 );
function my_custom_checkout_field_display_admin_order_meta( $order ){
     $order_id = method_exists( $order, 'get_id' ) ? $order->get_id() : $order->id;
     $ref_payco = $order->get_meta('refDavipay')??get_post_meta( $order_id, 'refPayco', true );
     $modo = $order->get_meta('modo')??get_post_meta( $order_id, 'modo', true );
     $fecha = $order->get_meta('fecha')??get_post_meta( $order_id, 'fecha', true );
     $franquicia = $order->get_meta('franquicia')??get_post_meta( $order_id, 'franquicia', true );
     $autorizacion = $order->get_meta('autorizacion')??get_post_meta( $order_id, 'autorizacion', true );
     if( null !== $ref_payco && null !== $fecha && null !== $franquicia && null !== $autorizacion
     ){
    echo '<br>
    <h3>Detalle de la transacción</h3>
    <div>
        <div class="order_data_column_container">
            <div class="order_data_column">
                <div class="address">    
                    <p><strong>'.__('Pago con Davipay').':</strong> ' . $ref_payco . '</p>
                    <p><strong>'.__('Modo').':</strong> ' . $modo . '</p>
                </div>
            </div>
            <div class="order_data_column">
                <div class="address">    
                    <p><strong>'.__('Fecha y hora transacción').':</strong> ' . $fecha . '</p>
                    <p><strong>'.__('Franquicia/Medio de pago').':</strong> ' . $franquicia . '</p>
                </div>
            </div>
            <div class="order_data_column">
                <div class="address">    
                    <p><strong>'.__('Código de autorización').':</strong> ' . $autorizacion . '</p>
                </div>
            </div>
        </div>
    </div>
    ';
     }

}


///////////////////////////////////////////////////////////////////////
add_action('woocommerce_checkout_create_order_line_item', 'add_custom_hiden_order_item_meta_data', 20, 4 );
function add_custom_hiden_order_item_meta_data( $item, $cart_item_key, $values, $order ) {

    // Set user meta custom field as order item meta
    if( $meta_value = get_user_meta( $order->get_user_id(), 'billing_enumber', true ) )
        $item->update_meta_data( 'pa_billing-e-number', $meta_value );
}

function epayco_cron_job_deactivation() {
    wp_clear_scheduled_hook('woocommerc_epayco_cron_hook');
    as_unschedule_action( 'woocommerce_davipay_cleanup_draft_orders' );
    $timestamp = wp_next_scheduled('woocommerce_davipay_cleanup_draft_orders');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'woocommerce_davipay_cleanup_draft_orders');
    }
}
register_deactivation_hook(__FILE__, 'epayco_cron_job_deactivation');

function payco_shop_order($postOrOrderObject) {
    try {
        $order = ($postOrOrderObject instanceof WP_Post) ? wc_get_order($postOrOrderObject->ID) : $postOrOrderObject;
        if (!$order instanceof WC_Order) {
            return false;
        }
        $logger = new WC_Logger();
        $paymentsIds   = explode(',', (string) $order->get_meta(WC_Gateway_Epayco::PAYMENTS_IDS, true));
        $lastPaymentId = trim(end($paymentsIds));
        $orderStatus = $order->get_status();
        $logger->add('Davipay_shop_order', $lastPaymentId);
        if (!$lastPaymentId) {
            return false;
        }
        if (in_array($orderStatus, ['pending', 'on-hold'], true)) {
            $epayco = new WC_Gateway_Epayco();
            $token  = $epayco->getApifyToken();
            if ($token && !isset($token['error'])) {
                $epayco_status = $epayco->getTransactionStatus($lastPaymentId, $token);
                if (!empty($epayco_status['success']) && isset($epayco_status['data']) && is_array($epayco_status['data'])) {
                    $epayco->epaycoUploadOrderStatus($epayco_status);
                }
            }
        }
    } catch (Exception $e) {
        throw new Exception('Couldn\'t find order'.$e->getMessage());
    }
}



add_action('add_meta_boxes_shop_order', 'payco_shop_order');
add_action('add_meta_boxes_woocommerce_page_wc-orders', 'payco_shop_order');


add_action('woocommerc_epayco_order_hook', 'woocommerce_davipay_cleanup_draft_orders');

register_deactivation_hook(__FILE__, 'epayco_cron_inactive');
function epayco_cron_inactive() {
    wp_clear_scheduled_hook('bf_epayco_event');
}
// function that registers new custom schedule
function bf_add_epayco_schedule( $schedules )
{
    $schedules[ 'every_five_minutes' ] = array(
        'interval' => 300,
        'display'  => 'Every 5 minutes',
    );

    return $schedules;
}

// function that schedules epayco event

function bf_schedule_epayco_event()
{
    // the actual hook to register new epayco schedule

    add_filter( 'cron_schedules', 'bf_add_epayco_schedule' );

    // schedule epayco event

    if( !wp_next_scheduled( 'bf_epayco_event' ) )
    {
        wp_schedule_event( time(), 'every_five_minutes', 'bf_epayco_event' );
    }
}
add_action( 'init', 'bf_schedule_epayco_event' );

// fire custom event

function bf_do_epayco_on_schedule()
{
    if (class_exists('WC_Gateway_Epayco')) {
        $ePayco = new WC_Gateway_Epayco();
        $ePayco->woocommerc_epayco_cron_job_funcion();
    }
    
}
add_action( 'bf_epayco_event', 'bf_do_epayco_on_schedule' );

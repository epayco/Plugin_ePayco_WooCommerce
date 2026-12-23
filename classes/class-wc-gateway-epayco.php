<?php

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
require_once EPAYCO_PLUGIN_CLASS_PATH . 'class-wc-transaction-epayco.php';

class WC_Gateway_Epayco extends WC_Payment_Gateway
{

    public static $logger;

    /**
     * Settings
     */
    public static $_settings = array();
    public const PAYMENTS_IDS = 'davipay_meta_data';
    public const PAYMENTS_IDS_LEGACY = 'epayco_meta_data';
    public const APPLIED_REF_PAYCO = 'davipay_applied_ref_payco';
    public const APIFLOW_STATE_CODES = array('Aceptada' => 1, 'Rechazada' => 2, 'Pendiente' => 3, 'Fallida' => 4);
    public const PENDING_SYNC_BATCH_SIZE = 20;
    public const APIFY_TOKEN_TRANSIENT = 'davipay_apify_token';
    public const APIFY_TOKEN_TTL = 600;
    public const APIFLOW_TRANSACTIONS_URL = 'https://apiflow.epayco.co/payment/api/v1/transactions/';
    protected $apifyStatusCode = 0;
    /**
     * Constructor for the gateway.
     *
     * @access public
     * @return void
     */
    public function __construct()
    {

        $this->id = 'epayco';
        //$this->version = '8.2.2';
        $logo_url_s3 = (defined('DAVIPAY_ROUTE_IMAGES_S3') && trim(DAVIPAY_ROUTE_IMAGES_S3) !== '')
            ? DAVIPAY_ROUTE_IMAGES_S3 . 'checkout/payment-methods/logo-checkout-payment-methods.svg'
            : CMS_ROUTE_IMAGES_S3 . 'checkout/payment-methods/logo-checkout-payment-methods.svg';
        $this->icon = apply_filters('woocommerce_' . $this->id . '_icon', $logo_url_s3);
        $this->method_title         = __('Davipay Checkout Gateway', 'woo-epayco-gateway');
        $this->method_description   = __('Acepta tarjetas de credito, depositos y transferencias.', 'woo-epayco-gateway');
        //$this->order_button_text = __('Pay', 'epayco_woocommerce');
        $this->has_fields           = false;
        $this->supports         = array(
            'products',
            'refunds',
        );
        // Load the settings
        $this->init_form_fields();
        $this->init_settings();
        // Define user set variables
        self::$_settings = get_option('woocommerce_epayco_settings');
        $this->title            = $this->get_option('title');
        //$this->max_monto = $this->get_option('monto_maximo');
        $this->description      = $this->get_option('description');
        // Actions
        add_action('valid-' . $this->id . '-standard-ipn-request', array($this, 'successful_request'));
        add_action('ePayco_init_validation', array($this, 'ePayco_successful_validation'));
        add_action('woocommerce_receipt_' . $this->id, array($this, 'receipt_page'));
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));

        // Payment listener/API hook
        add_action('woocommerce_api_wc_gateway_' . $this->id, array($this, 'check_ipn_response'));
        add_action('woocommerce_api_' . strtolower(get_class($this) . "Validation"), array($this, 'validate_ePayco_request'));

        add_action('woocommerce_checkout_create_order' . $this->id, array($this, 'add_expiration'));

        //Cron
        add_action('woocommerce_davipay_cleanup_draft_orders', [$this, 'delete_epayco_expired_draft_orders']);
        add_action('woocommerc_epayco_cron_hook', [$this, 'woocommerc_epayco_cron_job_funcion']);

        add_action('admin_init', [$this, 'install']);

        if (! $this->is_valid_for_use()) {
            $this->enabled = false;
        }

        if (empty(self::$logger)) {
            if (version_compare(WC_VERSION, '3.0', '<')) {
                self::$logger = new WC_Logger();
            } else {
                self::$logger = wc_get_logger();
            }
        }
    }





    /**
     * Installation related logic for Draft order functionality.
     *
     * @internal
     */
    public function install()
    {
        $this->maybe_create_cronjobs();
    }

    /**
     * Maybe create cron events.
     */
    protected function maybe_create_cronjobs()
    {
        $cron_data = $this->settings['cron_data'] == "yes" ? true : false;
        if ($cron_data) {
            if (function_exists('as_next_scheduled_action') && false === as_next_scheduled_action('woocommerce_davipay_cleanup_draft_orders')) {
                as_schedule_recurring_action(time() + 3600, 3600, 'woocommerce_davipay_cleanup_draft_orders');
            }
        }
    }


    public function woocommerc_epayco_cron_job_funcion()
    {
        if (isset($this->settings['cron_data'])) {
            $cron_data = $this->settings['cron_data'] == "yes" ? true : false;
            if ($cron_data) {
                $this->getEpaycoORders();
                $this->getWoocommercePendigsORders();
            }
        }
    }

    /**
     * Delete draft orders older than a day in batches of 20.
     *
     * Ran on a daily cron schedule.
     *
     * @internal
     */
    public function delete_epayco_expired_draft_orders()
    {
        $this->getEpaycoORders();
        $this->getWoocommercePendigsORders();
    }



    function is_valid_for_use()
    {
        if (! in_array(get_woocommerce_currency(), array('COP', 'USD'), true)) {
            return false;
        } else {
            return true;
        }
    }

    /**
     * Admin Panel Options
     *
     * @since 6.0.0
     */
    public function admin_options()
    {
        $validation_url = get_site_url() . "/";
        $validation_url = add_query_arg('wc-api', get_class($this) . "Validation", $validation_url);
        $logo_url = get_site_url() . "/";
        $logo_url = add_query_arg('wc-api', get_class($this) . "ChangeLogo", $logo_url);
		$locale= determine_locale();
		$validate_label = ( strpos( $locale, 'es' ) === 0 ) ? 'Validar' : 'Validate';
?>


        <div class="container-fluid">
            <div class="panel panel-default" style="">
                <img src="<?php echo esc_url((defined('DAVIPAY_ROUTE_IMAGES_S3') && trim(DAVIPAY_ROUTE_IMAGES_S3) !== '') ? DAVIPAY_ROUTE_IMAGES_S3 . 'Imagotipo/checkoutSmallWhite_01_v1.svg' : CMS_ROUTE_IMAGES_S3 . 'checkoutSmallWhite_01_v1.svg'); ?>">
                <div id="path_upload" hidden>
                    <?php esc_html_e($logo_url, 'text_domain'); ?>
                </div>
                <div id="path_davipay_s3" hidden>
                    <?php echo esc_url((defined('DAVIPAY_ROUTE_IMAGES_S3') && trim(DAVIPAY_ROUTE_IMAGES_S3) !== '') ? DAVIPAY_ROUTE_IMAGES_S3 : CMS_ROUTE_IMAGES_S3); ?>
                </div>
                <div id="path_validate" hidden>
                    <?php esc_html_e($validation_url, 'text_domain'); ?>
                </div>
                <div class="panel-heading">
                    <h3 class="panel-title"><i class="fa fa-pencil"></i><?php esc_html_e('Configuración Davipay', 'woo-epayco-gateway'); ?></h3>
                </div>
            </div>
            <div style="color: #31708f; background-color: #d9edf7; border-color: #bce8f1;padding: 10px;border-radius: 5px;">
                <?php esc_html_e('Este módulo le permite aceptar pagos seguros por la plataforma de pagos Davipay. Si el cliente decide pagar por Davipay, el estado del pedido cambiará a ', 'woo-epayco-gateway'); ?><b>
                    <?php esc_html_e(' Esperando Pago', 'woo-epayco-gateway'); ?></b>.
                <br><?php esc_html_e('Cuando el pago sea Aceptado o Rechazado, Davipay envía una confirmación a la tienda para cambiar el estado del pedido.', 'woo-epayco-gateway'); ?>
            </div>

            <?php if ($this->is_valid_for_use()) : ?>
                <table class="form-table epayco-table">
                    <?php
                    // Generate the HTML For the settings form.
                    $this->generate_settings_html();
                    ?>
                    <tr valign="top">
                        <th scope="row" class="titledesc">
                            <label for="woocommerce_epayco_enabled"><?php esc_html_e('Validar llaves', 'woo-epayco-gateway'); ?></label>
                            <span hidden id="public_key">0</span>
                            <span hidden id="private_key">0</span>
                        <td class="forminp">
                            <form method="post" action="#">
                                <label for="woocommerce_epayco_enabled">
                                </label>
               
						<input type="button" id="validar" class="button-primary woocommerce-save-button validar" value="<?php echo esc_attr( $validate_label ); ?>">
                                <p class="description">
                                    <?php esc_html_e('Validación de llaves PUBLIC_KEY y PRIVATE_KEY', 'woo-epayco-gateway'); ?>
                                </p>
                            </form>
                            <br>
                            <!-- The Modal -->
                            <div id="myModal" class="modal">
                                <!-- Modal content -->
                                <div class="modal-content">
                                    <span class="closeEpaycoModal">&times;</span>
                                    <center>
                                        <img id="epaycoModalImg" src="<?php echo DAVIPAY_ROUTE_IMAGES_S3 . 'admin/credentials/logos/warning/logo-credentials-warning.png' ?>">
                                    </center>
                                    <p id="epaycoCredentialTittle"><strong><?php esc_html_e('Llaves de comercio inválidas', 'woo-epayco-gateway'); ?></strong> </p>
                                    <p id="epaycoCredentialDescription"><?php esc_html_e('Las llaves Public Key, Private Key insertadas', 'woo-epayco-gateway'); ?><br><?php esc_html_e('del comercio son inválidas.', 'woo-epayco-gateway'); ?><br><?php esc_html_e('Consúltelas en el apartado de integraciones', 'woo-epayco-gateway'); ?> <br><?php esc_html_e('Llaves API en su Dashboard Davipay.', 'woo-epayco-gateway'); ?>,</p>
                                </div>
                                <span class="loader"></span>
                            </div>

                        </td>
                        </th>
                    </tr>
                </table><!--/.form-table-->
            <?php
            else :
                $currencies          = array('USD', 'COP');
                $formated_currencies = '';

                foreach ($currencies as $currency) {
                    $formated_currencies .= $currency . ', ';
                }
            ?>

        </div>






        <div class="inline error">
            <p><strong><?php esc_html_e('Gateway Disabled', 'woo-epayco-gateway');
                        ?>
                </strong>:
                <?php
                esc_html_e('Servired/Davipay only support ', 'woo-epayco-gateway');
                echo esc_html($formated_currencies);
                ?>
            </p>
        </div>
<?php
            endif;
        }

        /**
         * Initialise Gateway Settings Form Fields
         *
         * @access public
         * @return void
         */
        function init_form_fields()
        {
            $this->form_fields = include dirname(__FILE__) . '/epayco-settings.php';
            $epayco_langs   = array(
                '1'      => 'Español',
                '2'      => 'English - Inglés'
            );

            foreach ($epayco_langs as $epayco_lang => $valor) {
                $this->form_fields['epayco_lang']['options'][$epayco_lang] = $valor;
            }
        }

        function get_pages($title = false, $indent = true)
        {
            $wp_pages = get_pages('sort_column=menu_order');
            $page_list = array();
            if ($title) $page_list[] = $title;
            foreach ($wp_pages as $page) {
                $prefix = '';
                // show indented child pages?
                if ($indent) {
                    $has_parent = $page->post_parent;
                    while ($has_parent) {
                        $prefix .=  ' - ';
                        $next_page = get_page($has_parent);
                        $has_parent = $next_page->post_parent;
                    }
                }
                // add to page list array array
                $page_list[$page->ID] = $prefix . $page->post_title;
            }
            return $page_list;
        }

        /**
         * Generate the epayco form
         *
         * @param mixed $order_id
         * @return string
         */
        function generate_epayco_form($order_id)
        {
            global $woocommerce;
            $order = new WC_Order($order_id);
            $descripcionParts = array();

            $iva = 0;
            $ico = 0;

            foreach ($order->get_items('tax') as $item_id => $item) {
                $tax_label = trim(strtolower($item->get_label()));
                $tax_name = trim(strtolower($order->get_items_tax_classes()[0]));
                if ($tax_label == 'iva' || $tax_name == 'iva') {
                    $iva = round($order->get_total_tax(), 2);
                }

                if ($tax_label == 'ico' || $tax_name == 'ico') {
                    $ico = round($order->get_total_tax(), 2);
                }
            }

            //$iva = $iva !== 0 ? $iva :$order->get_total_tax();

            //$base_tax = ($iva !== 0) ? ($order->get_total() - $order->get_total_tax()): (($ico !== 0) ? ($order->get_total() - $order->get_total_tax()): $order->get_subtotal() );
            $base_tax = $order->get_total() - $iva - $ico;

            foreach ($order->get_items() as $product) {
                $product_name = sanitize_text_field($product['name']);
                $descripcionParts[] = $product_name;
            }

            $descripcion = implode(' - ', $descripcionParts);
            if (empty($descripcion)) {
                $descripcion = 'Orden #' . $order->get_id();
            }
            $currency = strtolower(get_woocommerce_currency());
            $testMode = $this->settings['epayco_testmode'] == "yes" ? true : false;
            $basedCountry = WC()->countries->get_base_country();
            $external = $this->settings['epayco_type_checkout']  == "true" ? 'standard' : 'onepage';
            $redirect_url = get_site_url() . "/";
            $redirect_url = add_query_arg('wc-api', get_class($this), $redirect_url);
            $redirect_url = add_query_arg('order_id', $order_id, $redirect_url);
            $response_url = add_query_arg('key', $order->get_order_key(), $redirect_url);
            $myIp = $this->getCustomerIp();
            $lang = $this->settings['epayco_lang'] == 1 ? "es" : "en";
            if ($this->get_option('epayco_url_confirmation') == 0) {
                $confirm_url = $redirect_url . '&confirmation=1';
            } else {
                $confirm_url = get_permalink($this->get_option('epayco_url_confirmation'));
            }

            $name_billing = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
            $address_billing = $order->get_billing_address_1();
            $phone_billing = @$order->billing_phone;
            $email_billing = @$order->billing_email;

            $orderStatus = "pending";
            $current_state = $order->get_status();
            if ($current_state != $orderStatus) {
                $order->update_status($orderStatus);
                // $order->add_order_note(__('Reintento de pago iniciado - Formulario de Davipay generado', 'woo-epayco-gateway'));
                $order->save();
                //$this->restore_order_stock($order->get_id(),"decrease");
            }

            $tokenResponse = $this->epyacoBerarToken();
            $bearerToken = ($tokenResponse && isset($tokenResponse['token'])) ? $tokenResponse['token'] : '';
            $payload  = array(
                "name" => substr($descripcion, 0, 30),
                "description" => substr($descripcion, 0, 240),
                "invoice" => (string)$order->get_id(),
                "currency" => $currency,
                "amount" => floatval($order->get_total()),
                "taxBase" => floatval($base_tax),
                "tax" => floatval($iva),
                "taxIco" => floatval($ico),
                "country" => $basedCountry,
                "lang" => $lang,
                "confirmation" => $confirm_url,
                "response" => $response_url,
                //  "response" => $redirect_url,
                "billing" => [
                    "name" => $name_billing,
                    "address" => $address_billing,
                    "email" => $email_billing,
                    "mobilePhone" => $phone_billing
                ],
                "autoclick" => true,
                //"ip"=>$myIp,
                "test" => $testMode,
                "extras" => [
                    "extra1" => (string)$order->get_id(),
                ],
                "extrasEpayco" => [
                    "extra5" => "P19"
                ],
                "epaycoMethodsDisable" => [],
                "method" => "POST",
                "checkout_version" => "2",
                "autoClick" => false,
                "noRedirectOnClose" => true,
                "forceResponse" => false, //mostrar detalle de orden
                "uniqueTransactionPerBill" => false,
            );
            $path = "payment/session/create";
            $newToken = ['token' => $bearerToken];
            $epayco_status_session = $this->getEpaycoSessionId($path, $payload, $newToken);

            if (is_array($epayco_status_session) && isset($epayco_status_session['success']) && $epayco_status_session['success']) {
                if (isset($epayco_status_session['data']) && is_array($epayco_status_session['data'])) {
                    $sessionId =  $epayco_status_session['data']['sessionId'];
                    $payload['sessionId'] = $sessionId;
                }
            } else {
                $messageError = '';
                if (is_array($epayco_status_session) && isset($epayco_status_session['textResponse'])) {
                    $messageError = $epayco_status_session['textResponse'];
                } elseif (is_array($epayco_status_session) && isset($epayco_status_session['titleResponse'])) {
                    $messageError = $epayco_status_session['titleResponse'];
                }

                $errorMessage = '';
                if (isset($epayco_status_session['data']['errors'])) {
                    $errors = $epayco_status_session['data']['errors'];
                    if (is_array($errors)) {
                        foreach ($errors as $error) {
                            if (isset($error['errorMessage'])) {
                                $errorMessage .= $error['errorMessage'] . "\n";
                            }
                        }
                    } else {
                        $errorMessage .= $errors . "\n";
                    }
                } elseif (isset($epayco_status_session['data']['error']['errores'])) {
                    $errores = $epayco_status_session['data']['error']['errores'];
                    if (is_array($errores)) {
                        foreach ($errores as $error) {
                            if (isset($error['errorMessage'])) {
                                $errorMessage .= $error['errorMessage'] . "\n";
                            }
                        }
                    } else {
                        $errorMessage .= $errores . "\n";
                    }
                }

                $processReturnFailMessage = trim($errorMessage ?: $messageError ?: 'Ocurrió un error de pago.');

                $processReturnFailMessage = nl2br(htmlspecialchars($processReturnFailMessage, ENT_QUOTES, 'UTF-8'));
                echo sprintf(
                    '<div style="
                        display: flex;
                        align-items: center;
                        flex-direction: column;
                    ">
                        <div>
                            <img style="width: 80px;" src="%s" alt="" />
                        </div>
                        <div style="text-align: center;font-size: large;font-weight: 500;">
                            <p>"%s"</p>
                        </div>
                    </div>',
                    esc_url(DAVIPAY_ROUTE_IMAGES_S3 . 'admin/credentials/logos/warning/logo-credentials-warning.png'),
                    $processReturnFailMessage
                );
            }
            $checkout =  base64_encode(json_encode([
                "sessionId" => $payload['sessionId'],
                "external" => $external,
                "test" => $testMode
            ]));
            echo sprintf(
                '<script
                    src="https://checkout.epayco.co/checkout-v2.js">
                </script>
                <script>
                    const params = JSON.parse(atob("%s"));
                    let {
                        sessionId,
                        external,
                        test
                    } = params; 
                    const checkout = ePayco.checkout.configure({
                        sessionId: sessionId,
                        type: external,
                        test: test
                    });
                    var bntPagar = document.getElementById("btn_epayco");
                    var openNewChekout = function () {
                        checkout.open();
                    }      
                    var openChekout = function () {
                        //bntPagar.style.pointerEvents = "none";
                        //bntPagar.style.opacity = "0.5";
                        openNewChekout();
                    }
                    bntPagar.addEventListener("click", openChekout);
                    setTimeout(function() {
                        openChekout();
                    }, 2000);
                </script>
            </form>
        </center>
        ',
                $checkout
            );
            wp_enqueue_script('epayco', 'https://checkout.epayco.co/checkout-v2.js', array(), '8.4.7', null);
            return '<form  method="post" id="appGateway">
		        </form>';
        }

        /**
         * @param WC_Order $order
         * @param bool $single
         *
         * @return mixed
         */
        public function getPaymentsIdMeta(WC_Order $order, bool $single = true, $key = null)
        {
            if ($key) return $order->get_meta($key, $single);
            return $order->get_meta(self::PAYMENTS_IDS, $single);
        }


        private function get_meta_fallback($order, $new_key, $old_key)
        {
            $value = $order->get_meta($new_key);
            if ($value === '' || $value === null) {
                $value = $order->get_meta($old_key);
            }
            return $value;
        }

        private function find_order_id_by_applied_ref($ref_payco)
        {
            $order_ids = wc_get_orders(array(
                'limit'      => 1,
                'return'     => 'ids',
                'status'     => 'any',
                'meta_key'   => self::APPLIED_REF_PAYCO,
                'meta_value' => $ref_payco,
            ));

            return empty($order_ids) ? 0 : absint(reset($order_ids));
        }
        /**
         * @param WC_Order $order
         * @param mixed $value
         *
         * @return void
         */
        public function setPaymentsIdData(WC_Order $order, $value, $key = null): void
        {
            try {
                $logger = new WC_Logger();
                if ($order instanceof WC_Order) {
                    if ($key) {
                        $order->update_meta_data($key, $value);
                    } else {
                        $order->add_meta_data(self::PAYMENTS_IDS, $value);
                    }
                    $order->save();
                }
            } catch (\Exception $ex) {
                $error_message = "Unable to update batch of orders on action got error: {$ex->getMessage()}";
                $logger->add($this->id, $error_message);
            }
        }



        /**
         * Process the payment and return the result
         *
         * @param int $order_id
         * @return array
         */
        function process_payment($order_id)
        {
            $order = new WC_Order($order_id);
            return array(
                'result'   => 'success',
                'redirect' => $order->get_checkout_payment_url(true),
            );
        }

        /**
         * Output for the order received page.
         * @param $order_id
         * @return void
         */
        function receipt_page($order_id)
        {
            echo ' <div class="loader-container">
                    <div class="loading"></div>
                </div>
                <p style="text-align: center;" class="epayco-title">
                    <span class="animated-points">' . esc_html__('Cargando métodos de pago', 'woo-epayco-gateway') . '</span>
                    <br><small class="epayco-subtitle"> ' . esc_html__('Si no se cargan automáticamente, haga clic en el botón. Pagar con Davipay', 'woo-epayco-gateway') . '</small>
                </p>';

            if ($this->settings['epayco_lang'] === "2") {
                $epaycoButtonImage =  DAVIPAY_ROUTE_IMAGES_S3 . 'checkout/checkout-button/logo-checkout-payment-button-ing.png';
            } else {
                $epaycoButtonImage =  DAVIPAY_ROUTE_IMAGES_S3 . 'checkout/checkout-button/logo-checkout-payment-button-es.png';
            }
            echo '<p>       
                 <center>
                    <a id="btn_epayco" href="#">
                        <img src="' . $epaycoButtonImage . '">
                    </a>
                 </center> 
               </p>';
            echo $this->generate_epayco_form($order_id);
        }

        /**
         * Check for Epayco HTTP Notification
         *
         * @return void
         */
        function check_ipn_response()
        {
            @ob_clean();

            if (! isset($_SERVER['REQUEST_METHOD'])) {
                status_header(400);
                wp_die(esc_html__('Solicitud inválida para el callback de Davipay.', 'woo-epayco-gateway'));
            }

            $request_method = strtoupper(wp_unslash($_SERVER['REQUEST_METHOD']));
            if (! in_array($request_method, array('POST', 'GET'), true)) {
                status_header(400);
                wp_die(esc_html__('Solicitud inválida para el callback de Davipay.', 'woo-epayco-gateway'));
            }

            $request_data = 'POST' === $request_method ? wp_unslash($_POST) : wp_unslash($_GET);
            $post = $this->sanitize_ipn_request_array($request_data);
            if (empty($post)) {
                status_header(400);
                wp_die(esc_html__('No se recibieron datos válidos para el callback de Davipay.', 'woo-epayco-gateway'));
            }

            header('HTTP/1.1 200 OK');
            do_action('valid-' . $this->id . '-standard-ipn-request', $post);
        }

        function validate_ePayco_request()
        {
            @ob_clean();
            if (! empty($_REQUEST)) {
                header('HTTP/1.1 200 OK');
                do_action("ePayco_init_validation", $_REQUEST);
            } else {
                wp_die('Do not access this page directly (Davipay)');
            }
        }

        private function sanitize_ipn_request_value($value, $type = 'text')
        {
            $value = wp_unslash($value);

            if (is_array($value)) {
                return array_map(function ($item) {
                    return sanitize_text_field((string) $item);
                }, $value);
            }

            switch ($type) {
                case 'int':
                    return absint($value);
                case 'float':
                    return floatval($value);
                case 'bool':
                    $bool_value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    return $bool_value !== null ? $bool_value : false;
                case 'text':
                default:
                    return sanitize_text_field((string) $value);
            }
        }

        private function sanitize_ipn_request_array(array $data): array
        {
            $sanitized = array();
            foreach ($data as $key => $value) {
                $sanitized[$key] = is_array($value)
                    ? array_map(function ($item) {
                        return sanitize_text_field((string) $item);
                    }, $value)
                    : sanitize_text_field((string) $value);
            }
            return $sanitized;
        }

        private function get_ipn_request_value(array $request_data, $key, $default = '', $type = 'text')
        {
            if (! isset($request_data[$key])) {
                return $default;
            }

            return $this->sanitize_ipn_request_value($request_data[$key], $type);
        }

        private function get_retry_or_received_url($order)
        {
            return $order->needs_payment() ? $order->get_checkout_payment_url(true) : $order->get_checkout_order_received_url();
        }

        private function log_security_event($message, array $context = array())
        {
            if (empty(self::$logger)) {
                self::$logger = wc_get_logger();
            }

            if (! empty($context)) {
                $message .= ' ' . wp_json_encode($context);
            }

            self::$logger->add($this->id, $message);
        }

        /**
         * Successful Payment!
         *
         * @access public
         * @param array $posted
         * @return void
         */
        function successful_request($validationData)
        {
            try {
                global $woocommerce;

                $request_data = array();

                if (is_array($validationData)) {
                    $request_data = $this->sanitize_ipn_request_array($validationData);
                }
                $request_data = array_merge(
                    $this->sanitize_ipn_request_array(wp_unslash($_GET)),
                    $this->sanitize_ipn_request_array(wp_unslash($_POST)),
                    $request_data
                );

                $order_id = $this->get_ipn_request_value($request_data, 'order_id', 0, 'int');
                if ($order_id <= 0) {
                    $this->log_security_event('Davipay callback rejected: missing valid order_id.', array(
                        'ref_payco' => $this->get_ipn_request_value($request_data, 'x_ref_payco', ''),
                    ));
					 self::$logger->add($this->id, 'paso 1');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $order = wc_get_order($order_id);
                if (! $order instanceof WC_Order) {
                    $this->log_security_event('Davipay callback rejected: order does not exist.', array(
                        'order_id' => $order_id,
                    ));
					   self::$logger->add($this->id, 'paso 2');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $isConfirmation = 1 === absint($this->get_ipn_request_value($request_data, 'confirmation', 0, 'int'));
                if ($order->get_payment_method() !== $this->id) {
                    $this->log_security_event('Davipay callback rejected: order uses a different payment method.', array(
                        'order_id' => $order_id,
                    ));
				   self::$logger->add($this->id, 'paso 3');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $has_valid_order_key = false;
                if (! $isConfirmation && array_key_exists('key', $request_data)) {
                    $order_key = $this->get_ipn_request_value($request_data, 'key', '');
                    if (! is_string($order_key) || '' === $order_key || ! hash_equals((string) $order->get_order_key(), $order_key)) {
                        $this->log_security_event('Davipay return rejected: missing or invalid order key.', array(
                            'order_id' => $order_id,
                        ));
						   self::$logger->add($this->id, 'paso 4');
                        status_header(400);
                        echo 'invalid';
                        return;
                    }
                    $has_valid_order_key = true;
                }

                $ref_payco = $this->get_ipn_request_value($request_data, 'ref_payco', '');
                $x_signature = $this->get_ipn_request_value($request_data, 'x_signature', '');
                $x_cod_transaction_state = $this->get_ipn_request_value($request_data, 'x_cod_transaction_state', 0, 'int');
                $x_ref_payco = $this->get_ipn_request_value($request_data, 'x_ref_payco', '');
                $x_transaction_id = $this->get_ipn_request_value($request_data, 'x_transaction_id', '');
                $x_amount = $this->get_ipn_request_value($request_data, 'x_amount', 0, 'float');
                $x_currency_code = $this->get_ipn_request_value($request_data, 'x_currency_code', '');
                $x_test_request = trim($this->get_ipn_request_value($request_data, 'x_test_request', ''));
                $x_approval_code = trim($this->get_ipn_request_value($request_data, 'x_approval_code', ''));
                $x_franchise = trim($this->get_ipn_request_value($request_data, 'x_franchise', ''));
                $x_fecha_transaccion = trim($this->get_ipn_request_value($request_data, 'x_fecha_transaccion', ''));
                $x_id_invoice = trim($this->get_ipn_request_value($request_data, 'x_id_invoice', '')); 

                $payco_reference = $isConfirmation ? $x_ref_payco : $ref_payco;
                $posted_transaction_state = $x_cod_transaction_state;
                $posted_signature = trim($x_signature);

                if ('' === $payco_reference) {
                    $this->log_security_event('Davipay callback rejected: missing ref_payco.', array(
                        'order_id' => $order_id,
                    ));
					   self::$logger->add($this->id, 'paso 5');
                    status_header(400);
                    echo 'invalid';
                    return;
                }
                $jsonData = $isConfirmation ? $this->getTransactionFromApiflow($payco_reference) : $this->getRefPayco($payco_reference);
                self::$logger->add($this->id, "respuesta Davipay: " . wp_json_encode(is_array($jsonData) ? $jsonData : []));

                if (is_null($jsonData)) {
                    sleep(3);
                    $jsonData = $isConfirmation ? $this->getTransactionFromApiflow($payco_reference) : $this->getRefPayco($payco_reference);
                    self::$logger->add($this->id, "respuesta Davipay: 2 " . wp_json_encode(is_array($jsonData) ? $jsonData : []));
                }
     
                if (!$jsonData) {
                    $this->log_security_event('Davipay callback rejected: payment failed or was cancelled.' . $jsonData);
					   self::$logger->add($this->id, 'paso 6');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $validationData = $jsonData;

                $request_data = array_merge($request_data, $this->sanitize_ipn_request_array($validationData));
                $x_signature = trim($this->get_ipn_request_value($request_data, 'x_signature', ''));
                $x_cod_transaction_state = $this->get_ipn_request_value($request_data, 'x_cod_transaction_state', 0, 'int');
                $x_ref_payco = trim($this->get_ipn_request_value($request_data, 'x_ref_payco', ''));
               
                
                if ($isConfirmation && $x_ref_payco !== $payco_reference) {
                    $this->log_security_event('Davipay callback rejected: consulted reference differs from posted reference.', array(
                        'order_id' => $order_id,
                        'x_ref_payco' => $payco_reference,
                    ));
					   self::$logger->add($this->id, 'paso 7');
                    status_header(400);
                    echo 'invalid';
                    return;
                }
                $x_transaction_id = $this->get_ipn_request_value($request_data, 'x_transaction_id', '');
                $x_amount = $this->get_ipn_request_value($request_data, 'x_amount', 0, 'float');
                $x_currency_code = trim($this->get_ipn_request_value($request_data, 'x_currency_code', ''));
                $x_test_request = trim($this->get_ipn_request_value($request_data, 'x_test_request', ''));
                $x_approval_code = trim($this->get_ipn_request_value($request_data, 'x_approval_code', ''));
                $x_franchise = trim($this->get_ipn_request_value($request_data, 'x_franchise', ''));
                $x_fecha_transaccion = trim($this->get_ipn_request_value($request_data, 'x_fecha_transaccion', ''));

                $required_fields = array(
                    'x_signature' => $x_signature,
                    'x_ref_payco' => $x_ref_payco,
                    'x_transaction_id' => $x_transaction_id,
                    'x_amount' => $x_amount,
                    'x_currency_code' => $x_currency_code,
                );
                $missing_fields = array_filter($required_fields, static function ($value) {
                    return '' === trim((string) $value);
                });

                if (! empty($missing_fields) || $x_cod_transaction_state <= 0 || empty($x_test_request)) {
                    $this->log_security_event('Davipay callback rejected: invalid required fields.', array(
                        'order_id' => $order_id,
                        'x_ref_payco' => $x_ref_payco,
                    ));

                    if (! $isConfirmation && empty($x_ref_payco) && $has_valid_order_key) {
                        wp_safe_redirect($this->get_retry_or_received_url($order));
                        exit;
                    }
					   self::$logger->add($this->id, 'paso 8');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                if ($isConfirmation && ($posted_transaction_state !== $x_cod_transaction_state || ! hash_equals($posted_signature, trim($x_signature)))) {
                    $this->log_security_event('Davipay callback rejected: posted data differs from ePayco transaction.', array(
                        'order_id' => $order_id,
                        'x_ref_payco' => $x_ref_payco,
                        'posted_state' => $posted_transaction_state,
                        'epayco_state' => $x_cod_transaction_state,
                    ));
					   self::$logger->add($this->id, 'paso 9');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $authSignature = $this->authSignature((string) $x_ref_payco, (string) $x_transaction_id, (string) $x_amount, (string) $x_currency_code);
                $signature_verified = hash_equals($authSignature, trim($x_signature));

                $payco_order_id = $this->get_ipn_request_value($request_data, 'x_id_invoice', 0, 'int');
                if ($payco_order_id !== $order_id) {
                    $this->log_security_event('Davipay callback rejected: transaction is not bound to this order.', array(
                        'order_id' => $order_id,
                        'x_ref_payco' => $x_ref_payco,
                    ));
					   self::$logger->add($this->id, 'paso 10');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $applied_order_id = $this->find_order_id_by_applied_ref($x_ref_payco);
                if ($applied_order_id > 0 && $applied_order_id !== $order_id) {
                    $this->log_security_event('Davipay callback rejected: ref_payco already applied to another order.', array(
                        'order_id' => $order_id,
                        'applied_order_id' => $applied_order_id,
                        'x_ref_payco' => $x_ref_payco,
                    ));
					   self::$logger->add($this->id, 'paso 11');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $message = '';
                $messageClass = '';
                $isTestTransaction = 'TRUE' === strtoupper($x_test_request) ? 'yes' : 'no';
                $isTestPluginMode = $this->settings['epayco_testmode'];

                $amount_matches = floatval($order->get_total()) === floatval($x_amount)
                    && strtoupper($x_currency_code) === strtoupper($order->get_currency());
                if ('yes' === $isTestPluginMode) {
                    $validation = $amount_matches;
                } elseif ('no' === $isTestPluginMode) {
                    $validation = $amount_matches && in_array($x_cod_transaction_state, array(1, 2, 3, 4, 10, 11), true);
                } else {
                    $validation = false;
                }

                if (! $signature_verified || ! $validation) {
                    $this->log_security_event('Davipay callback rejected: invalid signature or validation.', array(
                        'order_id' => $order_id,
                        'x_ref_payco' => $x_ref_payco,
                        'signature_verified' => $signature_verified,
                        'validation' => $validation,
                    ));
					   self::$logger->add($this->id, 'paso 12');
                    status_header(400);
                    echo 'invalid';
                    return;
                }

                $order->update_meta_data(self::APPLIED_REF_PAYCO, $x_ref_payco);
                $order->save();

                update_option('epayco_order_status', $isTestTransaction);
                $isTestMode = get_option('epayco_order_status') === 'yes' ? 'true' : 'false';

                $paymentsIdMetadata = $this->get_meta_fallback($order, self::PAYMENTS_IDS, self::PAYMENTS_IDS_LEGACY);
                $paymentsHistoryIdMetadata = $this->get_meta_fallback($order, 'davipay_meta_data_history', 'epayco_meta_data_history');
                $current_state = $order->get_status();

                if (empty($paymentsHistoryIdMetadata)) {
                    $this->setPaymentsIdData($order, $x_cod_transaction_state, 'davipay_meta_data_history');
                } else {
                    $order->update_meta_data('davipay_meta_data_history', $x_cod_transaction_state);
                    $order->save();
                }

                if (empty($paymentsIdMetadata)) {
                    $this->setPaymentsIdData($order, $x_ref_payco);
                } else {
                    $existingPayments = array_map('trim', explode(',', $paymentsIdMetadata));
                    if (!in_array($x_ref_payco, $existingPayments, true)) {
                        $existingPayments[] = $x_ref_payco;
                        $paymentsIdMetadata = implode(', ', $existingPayments);
                        $order->update_meta_data(self::PAYMENTS_IDS, $paymentsIdMetadata);
                        $order->save();
                    }
                }

                $message = '';
                $messageClass = '';
                $isTestTransaction = $x_test_request == 'TRUE' ? 'yes' : 'no';
                update_option('epayco_order_status', $isTestTransaction);
                $isTestMode = get_option('epayco_order_status') === 'yes' ? 'true' : 'false';

                if (!in_array($current_state, ['processing', 'completed', 'processing_test', 'completed_test', 'epayco-processing', 'epayco-completed', 'epayco_processing', 'epayco_completed', 'refunded'])) {
                    Epayco_Transaction_Handler::handle_transaction($order, [
                        'x_cod_transaction_state' => $x_cod_transaction_state,
                        'x_ref_payco'             => $x_ref_payco,
                        'x_fecha_transaccion'     => $x_fecha_transaccion,
                        'x_franchise'             => $x_franchise,
                        'x_approval_code'         => $x_approval_code,
                        'is_confirmation'         => $isConfirmation,
                    ], [
                        'test_mode'               => $isTestMode,
                        'end_order_state'         => $this->settings['epayco_endorder_state'],
                        'cancel_order_state'      => $this->settings['epayco_cancelled_endorder_state'],
                        'reduce_stock_pending'    => $this->get_option('epayco_reduce_stock_pending'),
                    ]);
                } else {
					   self::$logger->add($this->id, 'paso 13');
                    self::$logger->add($this->id, "Attempt to process in final status for order {$order_id}, current status: {$current_state}");
                }


                if ($isConfirmation) {
                    wp_send_json(array('success' => false, 'message' => (int) $x_cod_transaction_state), 200);
                } else {
                    if ($this->get_option('epayco_url_response') == 0) {
                        $redirect_url = $order->get_checkout_order_received_url();
                    } else {
                        $woocommerce->cart->empty_cart();
                        $redirect_url = get_permalink($this->get_option('epayco_url_response'));
                        $redirect_url = add_query_arg(['ref_payco' => $ref_payco], $redirect_url);
                    }
                }

                $arguments = array();
                foreach ($validationData as $key => $value) {
                    $arguments[$key] = $value;
                }

                unset($arguments["wc-api"]);
                $arguments['msg'] = urlencode($message);
                $arguments['type'] = $messageClass;
                $response_data = $this->settings['response_data'] == "yes" ? true : false;

                if ($response_data) {
                    $redirect_url = add_query_arg($arguments, $redirect_url);
                }

                wp_safe_redirect($redirect_url);
            } catch (\Exception $ex) {
                $error_message = "successful_request got error: {$ex->getMessage()}";
                self::$logger->add($this->id, $error_message);
                throw new Exception($error_message);
            }
        }

        public function getTransactionFromApiflow($refPayco)
        {
            $tokenResponse = $this->epyacoBerarToken();
            self::$logger->add($this->id, 'token 1 ' . (is_array($tokenResponse) && ! empty($tokenResponse['token']) ? 'received' : 'missing'));
            $bearerToken = is_array($tokenResponse) && isset($tokenResponse['token']) && is_string($tokenResponse['token'])
                ? trim($tokenResponse['token'])
                : '';
            self::$logger->add($this->id, 'bearer token ' . ('' !== $bearerToken ? 'available' : 'missing'));
            if ('' === $bearerToken) {
                self::$logger->add($this->id, 'Apiflow transaction lookup skipped: no bearer token was returned by login.');
                return false;
            }

            $data = $this->requestApiflowTransaction($refPayco, $bearerToken);
            self::$logger->add($this->id, 'data apiflow ' . (is_array($data) ? 'received' : 'unavailable'));

            if (false === $data) {
                return false;
            }

            return array(
                'x_ref_payco' => (string) ($data['refPayco'] ?? ''),
                'x_transaction_id' => (string) ($data['receipt'] ?? ''),
                'x_amount' => $data['amount'] ?? 0,
                'x_currency_code' => (string) ($data['currency'] ?? ''),
                'x_cod_transaction_state' => self::APIFLOW_STATE_CODES[$data['status']],
                'x_test_request' => $this->toTestRequestFlag($data['testMode'] ?? null),
                'x_approval_code' => (string) ($data['authorization'] ?? ''),
                'x_franchise' => (string) ($data['franchise'] ?? ''),
                'x_fecha_transaccion' => (string) ($data['date'] ?? ''),
                'x_extra1' => (string) ($data['extras']['extra1'] ?? ''),
                'x_id_invoice' => (string) ($data['invoice'] ?? ''),
            );
        }

        public function getTransactionStatus($refPayco, $token)
        {
            $data = $token ? $this->requestApiflowTransaction($refPayco, $token['token']) : false;
            self::$logger->add($this->id, 'data getTransactionStatus ' . (is_array($data) ? 'received' : 'unavailable'));
            if (false === $data) {
                return $this->getEpaycoStatusOrder('payment/transaction', array('referencePayco' => $refPayco), $token);
            }

            return array(
                'success' => true,
                'data' => array(
                    'transaction' => array(
                        'extra1' => (string) ($data['invoice'] ?? ''),
                        'status' => $data['status'],
                        'codeResponse' => self::APIFLOW_STATE_CODES[$data['status']],
                        'refPayco' => (string) ($data['refPayco'] ?? ''),
                        'date' => (string) ($data['date'] ?? ''),
                        'bank' => (string) ($data['franchise'] ?? ''),
                        'autorizacion' => (string) ($data['authorization'] ?? ''),
                        'testMode' => $data['testMode'] ?? null,
                    ),
                ),
            );
        }

        private function requestApiflowTransaction($refPayco, $bearerToken)
        {
            self::$logger->add($this->id, 'URL Apiflow consulta ' . $refPayco);
            $endpoint = self::APIFLOW_TRANSACTIONS_URL . rawurlencode($refPayco);
            self::$logger->add($this->id, 'endpoint consulta ' . wp_json_encode($endpoint));

            $response = wp_remote_get(
                self::APIFLOW_TRANSACTIONS_URL . rawurlencode($refPayco),
                array(
                    'timeout' => 15,
                    'headers' => array(
                        'Authorization' => 'Bearer ' . $bearerToken,
                        'Content-Type'  => 'application/json',
                        'Accept'        => 'application/json'
                    )
                )
            );

            if (is_wp_error($response)) {
                self::$logger->add(
                    $this->id,
                    'Apiflow transaction lookup transport error for ref_payco ' . $refPayco
                    . ' (error code: ' . sanitize_key((string) $response->get_error_code()) . ').'
                );
                return false;
            }

            $status_code = (int) wp_remote_retrieve_response_code($response);
            if (200 !== $status_code) {
                self::$logger->add($this->id, 'Apiflow transaction lookup returned HTTP ' . $status_code . ' for ref_payco ' . $refPayco . '.');
                return false;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (JSON_ERROR_NONE !== json_last_error()) {
                self::$logger->add($this->id, 'Apiflow transaction lookup returned invalid JSON (error code: ' . json_last_error() . ') for ref_payco ' . $refPayco . '.');
                return false;
            }

            if (! is_array($body) || empty($body['success']) || ! isset($body['data']) || ! is_array($body['data'])) {
                $success = is_array($body) && ! empty($body['success']);
                self::$logger->add(
                    $this->id,
                    'Apiflow transaction lookup returned an unusable response (success: '
                    . ($success ? 'true' : 'false') . ') for ref_payco ' . $refPayco . '.'
                );
                return false;
            }

            $data = $body['data'];
            if (! isset($data['status'], self::APIFLOW_STATE_CODES[$data['status']])) {
                self::$logger->add(
                    $this->id,
                    'Apiflow transaction lookup returned an unsupported transaction status for ref_payco '
                    . $refPayco . '.'
                );
                return false;
            }

            return $data;
        }

        private function toTestRequestFlag($testMode)
        {
            if (true === $testMode || 1 === $testMode) {
                return 'TRUE';
            }

            if (! is_string($testMode)) {
                return 'FALSE';
            }

            return in_array(strtolower(trim($testMode)), array('1', 'true', 'yes'), true) ? 'TRUE' : 'FALSE';
        }

        public function getRefPayco($refPayco)
        {

            $url = 'https://secure.epayco.co/validation/v1/reference/' . rawurlencode($refPayco);
            $response = wp_remote_get($url);

            if (is_wp_error($response)) {
                self::$logger->add($this->id, $response->get_error_message());
                return false;
            }

            $body = wp_remote_retrieve_body($response);
            $jsonData = @json_decode($body, true);
            if (isset($jsonData['status']) && !$jsonData['status']) {
                $responseNewData = wp_remote_get('https://ms-checkout-response-transaction.epayco.co/checkout/history?historyId=' . rawurlencode($refPayco));
                if ($responseNewData === false or is_wp_error($responseNewData)) {
                    self::$logger->add($this->id, $responseNewData->get_error_message());
                    return false;
                }
                $bodySecondrequest = wp_remote_retrieve_body($responseNewData);
                $jsonNewData = @json_decode($bodySecondrequest, true);
                $validationData = [];
                if (isset($jsonNewData)) {
                    $responseDataDetail = wp_remote_get('https://cms.epayco.co/transaction/' . $jsonNewData['ePaycoID']);
                    if (is_wp_error($responseDataDetail)) {
                        self::$logger->add($this->id, $responseDataDetail->get_error_message());
                        return false;
                    }
                    $responseDataDetail = wp_remote_retrieve_body($responseDataDetail);
                    $jsonDataDetail = @json_decode($responseDataDetail, true);
                    if ($jsonDataDetail['success']) {
                        $validationData = $jsonDataDetail['data']['transaction'];
                        $url_shop = $validationData['extra2'];
                        $id_order = $validationData['extra1'];
                        $confirmation = false;
                        $x_cod_transaction_state = (int)trim($validationData['codTransactionState']);
                        $payment_id = $validationData['extra1'];
                        $ref_payco = $refPayco;
                        $x_ref_payco = $validationData['refPayco'];
                        $x_transaction_id = $validationData['transactionId'];
                        $x_id_invoice = trim((string) $validationData['extra1']);
                        $x_signature = trim($validationData['signature']);
                        $x_amount = $validationData['amount'];
                        $x_currency_code = $validationData['currency'];
                        $x_franchise = $validationData['franchise'];
                        $x_test_request = $this->toTestRequestFlag($validationData['testMode'] ?? null);
                        $x_fecha_transaccion = $validationData['date'];
                        $x_approval_code = $validationData['autorizacion'];
                    } else {
                        switch ($jsonNewData['status']) {
                            case "Aprobada":
                                $x_cod_transaction_state = 1;
                                break;
                            case "Pendiente":
                            case "iniciada":
                                $x_cod_transaction_state = 3;
                                break;
                            default:
                                $x_cod_transaction_state = 2;
                                break;
                        }
                        $url_shop = parse_url($jsonNewData['data']['urlRedirect'], PHP_URL_HOST);
                        $id_order = $jsonNewData['storeReference'];
                        $ref_payco = $jsonNewData['ePaycoID'];
                        $confirmation = false;
                        $payment_id = '';
                        $x_amount = $jsonNewData['total'];
                        $x_signature = 'Authorized';
                        $x_currency_code = 'COP';
                        $x_franchise = $jsonNewData['franchise'];
                    }
                } else {
                    //header("location: error.php?ref_payco=".$refPayco);
                    return false;
                }
            } else {
                $validationData = $jsonData['data'];
                $x_signature = trim($validationData['x_signature']);
                $x_cod_transaction_state = (int)trim($validationData['x_cod_transaction_state']) ?
                    (int)trim($validationData['x_cod_transaction_state']) : (int)trim($validationData['x_cod_response']);
                $x_ref_payco = trim($validationData['x_ref_payco']);
                $x_transaction_id = trim($validationData['x_transaction_id']);
                $x_amount = trim($validationData['x_amount']);
                $x_currency_code = trim($validationData['x_currency_code']);
                $x_test_request = trim($validationData['x_test_request']);
                $x_approval_code = trim($validationData['x_approval_code']);
                $x_franchise = trim($validationData['x_franchise']);
                $x_fecha_transaccion = trim($validationData['x_fecha_transaccion']);
                $x_id_invoice = trim($validationData['x_id_invoice']);
            }
            return  $paylod = [
                'x_signature' => $x_signature,
                'x_cod_transaction_state' => $x_cod_transaction_state,
                'x_ref_payco' => $x_ref_payco,
                'x_transaction_id' => $x_transaction_id,
                'x_amount' => $x_amount,
                'x_currency_code' => $x_currency_code,
                'x_test_request' => $x_test_request,
                'x_approval_code' => $x_approval_code,
                'x_franchise' => $x_franchise,
                'x_fecha_transaccion' => $x_fecha_transaccion,
                'x_id_invoice' => $x_id_invoice
            ];
        }

        public function authSignature($x_ref_payco, $x_transaction_id, $x_amount, $x_currency_code)
        {
            $signature = hash(
                'sha256',
                trim($this->settings['epayco_customerid']) . '^'
                    . trim($this->settings['epayco_secretkey']) . '^'
                    . $x_ref_payco . '^'
                    . $x_transaction_id . '^'
                    . $x_amount . '^'
                    . $x_currency_code
            );
            return $signature;
        }

        function add_expiration($order, $data)
        {
            $items_count  = WC()->cart->get_cart_contents_count();

            $order->update_meta_data('expiration_date', date('Y-m-d H:i:s', strtotime('+' . ($items_count * 60) . ' minutes')));
        }

        /**
         * @param $validationData
         */
        function ePayco_successful_validation($validationData)
        {
            $username = sanitize_text_field($validationData['epayco_publickey']);
            $password = sanitize_text_field($validationData['epayco_privatey']);
            $response = wp_remote_post('https://apify.epayco.co/login', array(
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($username . ':' . $password),
                ),
            ));
            $data = json_decode(wp_remote_retrieve_body($response));
            if ($data->token) {
                $response = wp_remote_get("https://secure.payco.co/restpagos/validarllaves?public_key=" . trim($username));

                if (is_wp_error($response)) {
                    error_log('Davipay validation: ' . $response->get_error_message());
                    if (class_exists('WC_Logger')) {
                        $logger = wc_get_logger();
                        $logger->info("checkout_error" . $response->get_error_message());
                    }
                    return wp_send_json("{success:false}");
                }

                $body = wp_remote_retrieve_body($response);
                return wp_send_json($body);
            } else {
                if (class_exists('WC_Logger')) {
                    $logger = wc_get_logger();
                    $logger->info("checkout_error" . json_encode($data));
                }
                return wp_send_json("{success:false}");
            }
        }

        function string_sanitize($string, $force_lowercase = true, $anal = false)
        {

            $strip = array("~", "`", "!", "@", "#", "$", "%", "^", "&", "*", "(", ")", "_", "=", "+", "[", "{", "]", "}", "\\", "|", ";", ":", "\"", "'", "&#8216;", "&#8217;", "&#8220;", "&#8221;", "&#8211;", "&#8212;", "â€”", "â€“", ",", "<", ".", ">", "/", "?");
            $clean = trim(str_replace($strip, "", strip_tags($string)));
            $clean = preg_replace('/\s+/', "_", $clean);
            $clean = ($anal) ? preg_replace("/[^a-zA-Z0-9]/", "", $clean) : $clean;
            return $clean;
        }


        public function getCustomerIp()
        {
            $ipaddress = '';
            if (isset($_SERVER['HTTP_CLIENT_IP']))
                $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
            else if (isset($_SERVER['HTTP_X_FORWARDED_FOR']))
                $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
            else if (isset($_SERVER['HTTP_X_FORWARDED']))
                $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
            else if (isset($_SERVER['HTTP_X_CLUSTER_CLIENT_IP']))
                $ipaddress = $_SERVER['HTTP_X_CLUSTER_CLIENT_IP'];
            else if (isset($_SERVER['HTTP_FORWARDED_FOR']))
                $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
            else if (isset($_SERVER['HTTP_FORWARDED']))
                $ipaddress = $_SERVER['HTTP_FORWARDED'];
            else if (isset($_SERVER['REMOTE_ADDR']))
                $ipaddress = $_SERVER['REMOTE_ADDR'];
            else
                $ipaddress = 'UNKNOWN';
            return $ipaddress;
        }

        public function getEpaycoORders()
        {
            try {
                $orders = wc_get_orders(array(
                    'limit'    => -1,
                    'status'   => 'on-hold',
                    'meta_query' => array(
                        'key' => self::PAYMENTS_IDS
                    )
                ));
                $ref_payco_list = [];
                foreach ($orders as $order) {
                    $ref_payco = $this->syncOrderStatus($order);
                    if ($ref_payco) {
                        $ref_payco_list[] = $ref_payco;
                    }
                }
                if (is_array($ref_payco_list) && !empty($ref_payco_list)) {
                    $token = $this->getApifyToken();
                    if ($token) {
                        foreach ($ref_payco_list as $ref_payco) {
                            $epayco_status = $this->getTransactionStatus($ref_payco, $token);
                            if ($epayco_status['success']) {
                                if (isset($epayco_status['data']) && is_array($epayco_status['data'])) {
                                    $this->epaycoUploadOrderStatus($epayco_status);
                                }
                            }
                        }
                    }
                }
            } catch (\Exception $ex) {
                $error_message = "Unable to update batch of orders on action got error: {$ex->getMessage()}";
                self::$logger->add($this->id, $error_message);
                throw new Exception($error_message);
            }
        }

        public function getWoocommercePendigsORders()
        {
            try {
                $orders = wc_get_orders([
                    'limit'        => self::PENDING_SYNC_BATCH_SIZE,
                    'status'       => 'pending',
                    'payment_method' => 'epayco',
                    'orderby'      => 'date',
                    'order'        => 'ASC',
                ]);
                $token = $this->getApifyToken();
                foreach ($orders as $order) {
                    $orderId = $order->get_id();
                    if ($token) {
                        $path = "transaction/detail";
                        $data = ["filter" => ["referenceClient" => $orderId]];
                        $epayco_status = $this->getEpaycoStatusOrder($path, $data, $token);
                        if ($epayco_status['success']) {
                            if (isset($epayco_status['data']) && is_array($epayco_status['data'])) {
                                foreach ($epayco_status['data'] as $epaycoData) {
                                    $refPayco = $epaycoData['referencePayco'];
                                }
                                $epaycoOrder = [
                                    'refPayco' => $refPayco
                                ];
                                $paymentsIdMetadata = $this->getPaymentsIdMeta($order);
                                if (empty($paymentsIdMetadata)) {
                                    $this->setPaymentsIdData($order, implode(', ', $epaycoOrder));
                                }
                                foreach ($epaycoOrder as $paymentId) {
                                    $paymentDetailMetadata = $order->get_meta($paymentId);
                                    if (empty($paymentDetailMetadata)) {
                                        $order->update_meta_data(self::PAYMENTS_IDS, $paymentId);
                                        $order->save();
                                    }
                                }
                                $epayco_status = $this->getTransactionStatus($refPayco, $token);
                                if ($epayco_status['success']) {
                                    if (isset($epayco_status['data']) && is_array($epayco_status['data'])) {
                                        $this->epaycoUploadOrderStatus($epayco_status);
                                    }
                                }
                            }
                        }
                    }
                }
            } catch (\Exception $ex) {
                $error_message = "Unable to update batch of orders on action got error: {$ex->getMessage()}";
                self::$logger->add($this->id, $error_message);
                throw new Exception($error_message);
            }
        }

        public function getEpaycoSessionId($path, $data, $token)
        {
            if ($token) {
                $headers = [
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $token['token'],
                ];
                return $this->epayco_realizar_llamada_api($path, $data, $headers);
            }
        }

        public function getEpaycoStatusOrder($path, $data, $token)
        {
            if (!$token) {
                return false;
            }

            $response = $this->requestEpaycoStatus($path, $data, $token);
            if (false === $response && in_array($this->apifyStatusCode, [401, 403], true)) {
                $fresh = $this->getApifyToken(true);
                if ($fresh) {
                    return $this->requestEpaycoStatus($path, $data, $fresh);
                }
            }

            return $response;
        }

        private function requestEpaycoStatus($path, $data, $token)
        {
            $headers = [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $token['token'],
            ];

            return $this->epayco_realizar_llamada_api($path, $data, $headers);
        }

        public function getApifyToken($forceRefresh = false)
        {
            if (!$forceRefresh) {
                $cached = get_transient(self::APIFY_TOKEN_TRANSIENT);
                if (is_array($cached) && !empty($cached['token'])) {
                    return $cached;
                }
            }

            delete_transient(self::APIFY_TOKEN_TRANSIENT);
            $login = $this->epyacoBerarToken();
            if (!is_array($login) || empty($login['token'])) {
                return false;
            }

            $token = ['token' => $login['token']];
            set_transient(self::APIFY_TOKEN_TRANSIENT, $token, self::APIFY_TOKEN_TTL);

            return $token;
        }

        public function epaycoUploadOrderStatus($epayco_status)
        {
            $order_id = isset($epayco_status['data']['transaction']['extra1']) ? $epayco_status['data']['transaction']['extra1'] : null;
            // $x_cod_transaction_state = isset($epayco_status['data']['x_cod_transaction_state']) ? $epayco_status['data']['x_cod_transaction_state'] : null;
            $status = isset($epayco_status['data']['transaction']['status']) ? $epayco_status['data']['transaction']['status'] : null;
            $ePaycoStatus = strtolower($status);
            $x_ref_payco = isset($epayco_status['data']['transaction']['refPayco']) ? $epayco_status['data']['transaction']['refPayco'] : null;
            $x_fecha_transaccion = isset($epayco_status['data']['transaction']['date']) ? $epayco_status['data']['transaction']['date'] : null;
            $x_franchise = isset($epayco_status['data']['transaction']['bank']) ? $epayco_status['data']['transaction']['bank'] : null;
            $x_approval_code = isset($epayco_status['data']['transaction']['autorizacion']) ? $epayco_status['data']['transaction']['autorizacion'] : null;
            $x_cod_transaction_state =  isset($epayco_status['data']['transaction']['codeResponse']) ? $epayco_status['data']['transaction']['codeResponse'] : $this->get_epayco_estado_codigo_detallado($ePaycoStatus);
            $transactionTestMode = $epayco_status['data']['transaction']['testMode'] ?? null;
            $isTestMode = null === $transactionTestMode
                ? (get_option('epayco_order_status') == "yes" ? "true" : "false")
                : ('TRUE' === $this->toTestRequestFlag($transactionTestMode) ? "true" : "false");
            if ($order_id) {
                $order = wc_get_order($order_id);
                if ($order instanceof WC_Order && $order->get_payment_method() === $this->id) {
                    Epayco_Transaction_Handler::handle_transaction($order, [
                        'x_cod_transaction_state' => $x_cod_transaction_state,
                        'x_ref_payco'             => $x_ref_payco,
                        'x_fecha_transaccion'     => $x_fecha_transaccion,
                        'x_franchise'             => $x_franchise,
                        'x_approval_code'         => $x_approval_code,
                        'is_confirmation'         => true,
                    ], [
                        'test_mode'               => $isTestMode,
                        'end_order_state'         => $this->settings['epayco_endorder_state'],
                        'cancel_order_state'      => $this->settings['epayco_cancelled_endorder_state'],
                        'reduce_stock_pending'    => $this->get_option('epayco_reduce_stock_pending'),
                    ]);
                }
            }
        }

        public function get_epayco_estado_codigo_detallado($estado_texto)
        {
            $estado_texto = strtolower(trim($estado_texto));

            switch ($estado_texto) {
                case 'aprobada':
                case 'aceptada':
                    return 1;

                case 'abandonada':
                    return 10;

                case 'fallida':
                    return 4;

                case 'cancelada':
                    return 11;

                case 'rechazada':
                    return 2;

                case 'pendiente':
                    return 3;

                case 'retenido':
                    return 7;

                case 'reversada':
                case 'reversado':
                    return 6;

                default:
                    return 0;
            }
        }

        public function syncOrderStatus(\WC_Order $order): string
        {
            $paymentsIds   = explode(',', $order->get_meta(self::PAYMENTS_IDS));
            $lastPaymentId = trim(end($paymentsIds));
            if ($lastPaymentId) {
                return $lastPaymentId;
            } else {
                return false;
            }
        }

        public function epyacoBerarToken()
        {
            $publicKey = trim($this->settings['epayco_publickey'] ?? '');
            $privateKey = trim($this->settings['epayco_privatekey'] ?? '');

            if ('' === $publicKey || '' === $privateKey) {
                self::$logger->add($this->id, 'Missing Davipay PUBLIC_KEY or PRIVATE_KEY.');
                return false;
            }

            $bearer_token = base64_encode($publicKey . ':' . $privateKey);

            $headers = array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Basic ' . $bearer_token,
            );

            return $this->epayco_realizar_llamada_api('login', [], $headers);
        }

        public function epayco_realizar_llamada_api($path, $data, $headers, $method = 'POST')
        {
            try {
                $url = 'https://apify.epayco.co/' . $path;

                $body = '';
                if (is_array($data) && !empty($data)) {
                    $body = wp_json_encode($data);
                } elseif (is_string($data) && !empty($data)) {
                    $body = $data;
                }

                $args = [
                    'headers' => $headers,
                    'timeout' => 15,
                    'method'  => strtoupper($method),
                ];

                if (!empty($body)) {
                    $args['body'] = $body;
                }

                $response = wp_remote_request($url, $args);
                if (is_wp_error($response)) {
                    $error_message = $response->get_error_message();
                    self::$logger->add($this->id, "Error when making the call to the Davipay API: " . $error_message);
                    error_log("Error when making the call to the Davipay API: " . $error_message);
                    return false;
                } else {
                    $response_body = wp_remote_retrieve_body($response);
                    $status_code = wp_remote_retrieve_response_code($response);
                    $this->apifyStatusCode = (int) $status_code;
                    if ($status_code == 200) {
                        $responseTransaction = json_decode($response_body, true);
                        return $responseTransaction;
                    } else {
                        self::$logger->add($this->id, "Error in the Davipay API response, status code: " . $status_code);
                        error_log("Error in the Davipay API response, status code: " . $status_code);
                        return false;
                    }
                }
            } catch (\Exception $e) {
                self::$logger->add($this->id, "Error when making the call to the Davipay API: " . $e->getMessage());
                error_log("Error when making the call to the Davipay API: " . $e->getMessage());
                return false;
            }
        }
    }
                    

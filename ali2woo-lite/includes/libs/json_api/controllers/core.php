<?php
// phpcs:ignoreFile WordPress.Security.NonceVerification.Recommended
namespace AliNext_Lite;;

/*
Controller name: Core
Controller description: Basic introspection methods
 */

use Exception;

class JSON_API_Core_Controller
{

    protected GlobalSystemMessageService $GlobalSystemMessageService;
    protected ProductImport $ProductImportModel;
    protected Woocommerce $WoocommerceModel;
    protected ProductService $ProductService;
    protected Aliexpress $AliexpressModel;
    protected PriceFormulaService $PriceFormulaService;
    protected ProductImportTransactionService $ProductImportTransactionService;
    protected PurchaseCodeInfoService $PurchaseCodeInfoService;

    public function __construct(
        GlobalSystemMessageService $GlobalSystemMessageService,
        ProductImport $ProductImportModel,
        Woocommerce $WoocommerceModel,
        ProductService $ProductService,
        Aliexpress $AliexpressModel,
        PriceFormulaService $PriceFormulaService,
        ProductImportTransactionService $ProductImportTransactionService,
        PurchaseCodeInfoService $PurchaseCodeInfoService
    ) {

        $this->GlobalSystemMessageService = $GlobalSystemMessageService;
        $this->ProductImportModel = $ProductImportModel;
        $this->WoocommerceModel = $WoocommerceModel;
        $this->ProductService = $ProductService;
        $this->AliexpressModel = $AliexpressModel;
        $this->PriceFormulaService = $PriceFormulaService;
        $this->ProductImportTransactionService = $ProductImportTransactionService;
        $this->PurchaseCodeInfoService = $PurchaseCodeInfoService;

        //todo: perhaps it would be better to move this call to some other controller
        $this->GlobalSystemMessageService->clear();
    }

    public function permissions($method)
    {
        global $a2wl_json_api;
        $protected_methods = array('add_product', 'del_product', 'get_products_info', 'get_settings');
        if (in_array($method, $protected_methods, true)) {
            $a2wl_key = $a2wl_json_api->query->get('a2w-key');
            return !empty($a2wl_key) && $a2wl_json_api->query->is_valid_api_key($a2wl_key);
        }
        return true;
    }

    public function info()
    {
        global $a2wl_json_api;
        $controller = $a2wl_json_api->query->controller;
        if (!empty($controller)) {
            if (!$a2wl_json_api->is_valid_controller($controller)) {
                $a2wl_json_api->error("Unknown controller '$controller'.");
            }
            return $a2wl_json_api->controller_info($controller);
        } else {
            $active_controllers = explode(',', get_setting('json_api_controllers'));
            $controllers = array_intersect($a2wl_json_api->get_controllers(), $active_controllers);
            return array(
                'json_api_version' => A2WL_JSON_API_VERSION,
                'controllers' => array_values($controllers),
            );
        }
    }

    public function add_product()
    {
        /**
         * @var JSON_API $a2wl_json_api
         */
        global $a2wl_json_api;
        $result = [];


        $externalId = isset($_REQUEST['id']) ? sanitize_text_field($_REQUEST['id']) : null;

        if (!$externalId) {
            $a2wl_json_api->error("No ID specified. Include 'id' var in your request.");
        }

        $apdRaw = isset($_REQUEST['apd']) ? sanitize_text_field($_REQUEST['apd']) : '';

        $Product = [
            ImportedProductService::FIELD_EXTERNAL_PRODUCT_ID => $externalId
        ];

        $apd = !empty($apdRaw)
            ? ['data' => ['apd' => json_decode(stripslashes($apdRaw))]]
            : [];

        a2wl_init_error_handler();
        try {
            $result = $this->ProductImportTransactionService->executeWithProductData($Product, $apd);
            restore_error_handler();
        }
        catch (Exception $Exception) {
            $a2wl_json_api->error($Exception->getMessage());
        }


        return $result;
    }

    public function del_product()
    {
        global $a2wl_json_api;

        $product_id = $_REQUEST['id'];
        if (empty($product_id)) {
            $a2wl_json_api->error("No ID specified. Include 'id' var in your request.");
        } else {
            $this->ProductImportModel->del_product($product_id);
        }
        return array();
    }

    public function get_products_info()
    {
        global $a2wl_json_api;
        if (!empty($_REQUEST['id'])) {
            $products = array();
            $ids = array_map('trim', is_array($_REQUEST['id']) ? $_REQUEST['id'] : explode(",", $_REQUEST['id']));
            foreach ($ids as $id) {
                $product = array('id' => $id);
                $product['imported'] = !!$this->WoocommerceModel->get_product_id_by_external_id($id) ||
                !!$this->ProductImportModel->get_product($id);
                $products[] = $product;
            }
            return array('products' => $products);
        } else {
            $a2wl_json_api->error("You should pass products id.");
        }
    }

    public function get_settings(): array
    {
        global $a2wl_json_api;

        $localizator = AliexpressLocalizator::getInstance();

        $settings = [
            'a2w_fulfillment_prefship' => get_setting('fulfillment_prefship', 'ePacket'),
            'a2w_aliship_shipto' => get_setting('aliship_shipto', 'US'),
            'a2w_import_language' => $localizator->language,
            'a2w_import_locale' => $localizator->getLangCode(),
            'a2w_local_currency' => $localizator->currency,
            'a2wl_chrome_ext_import' => a2wl_check_defined('A2WL_CHROME_EXT_IMPORT'),
            'a2wl_premium' => false
        ];

        if (EditionHelper::isFull()) {
            $PurchaseCodeInfo = $this->PurchaseCodeInfoService->getFromCache();
            $supportedUntilTimestamp = $PurchaseCodeInfo->getSupportedUntilStamp();
            if ($supportedUntilTimestamp && $supportedUntilTimestamp >= time()) {
                $settings['a2wl_premium'] = true;
            }
        }

        return ['settings' => $settings];
    }

}

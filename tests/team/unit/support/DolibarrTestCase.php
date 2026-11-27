<?php
/**
 * Base test case: rebuilds a clean Dolibarr global environment before every test
 * so tests are independent and order does not matter.
 *
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;

/** Hook manager double: lets a test decide what the 'stockMovementCreate' hook returns. */
class StubHookManager extends \HookManager
{
    public int $nextResult = 0;
    public string $nextResPrint = '';
    /** @var array[] contexts passed to initHooks() */
    public array $initCalls = [];
    /** @var array[] [method, parameter keys, currentcontext] of each executeHooks() call */
    public array $execCalls = [];

    public function initHooks($arraycontext)
    {
        $this->initCalls[] = $arraycontext;
        return 1;
    }

    public function executeHooks($method, $parameters = array(), &$object = null, &$action = '')
    {
        $this->execCalls[] = [$method, array_keys($parameters), $parameters['currentcontext'] ?? null];
        $this->resPrint = $this->nextResPrint;
        return $this->nextResult;
    }
}

/**
 * Seam subclass of the REAL MouvementStock. Only the trigger dispatch (notifications / agenda —
 * NOT part of the business rules under test) can be replaced. When triggerResult is null the real
 * CommonObject::call_trigger() runs. _create(), livraison(), reception() and the private helpers
 * createBatch() / getBatchCount() / _createSubProduct() are NEVER overridden — they run for real
 * and are driven through the ScriptedDB.
 */
class TestableMouvementStock extends \MouvementStock
{
    public ?int $triggerResult = null;

    public function call_trigger($triggerName, $user)
    {
        if ($this->triggerResult === null) {
            return parent::call_trigger($triggerName, $user);
        }
        if ($this->triggerResult < 0) {
            $this->errors[] = 'Simulated trigger failure';
        }
        return $this->triggerResult;
    }
}

abstract class DolibarrTestCase extends TestCase
{
    protected ScriptedDB $db;
    protected StubHookManager $hooks;
    protected \User $user;

    protected function setUp(): void
    {
        global $conf, $langs, $hookmanager, $db, $user, $mysoc, $action;

        $db = $this->db = new ScriptedDB();

        $conf = new \Conf();
        $conf->entity = 1;
        $conf->global->MAIN_LANG_DEFAULT = 'en_US';
        $conf->global->STOCK_ALLOW_NEGATIVE_TRANSFER = 0; // test basis: negative stock disabled
        // Rounding settings normally loaded from llx_const by Conf::setValues()
        $conf->global->MAIN_MAX_DECIMALS_UNIT = 5;
        $conf->global->MAIN_MAX_DECIMALS_TOT = 2;
        $conf->global->MAIN_MAX_DECIMALS_SHOWN = 8;
        $conf->modules = ['product' => 'product', 'stock' => 'stock'];
        $conf->productbatch = (object) ['enabled' => 0];
        $conf->api = (object) ['dir_temp' => DOL_DATA_ROOT . '/api/temp'];
        $conf->modules_parts = ['triggers' => [], 'hooks' => [], 'models' => [], 'substitutions' => []];
        $conf->db = (object) ['type' => 'mysqli', 'prefix' => 'llx_', 'character_set' => 'utf8', 'dolibarr_main_db_collation' => 'utf8_unicode_ci'];
        $conf->file = (object) ['instance_unique_id' => 'sqe-test', 'character_set_client' => 'UTF-8', 'dol_document_root' => ['main' => DOL_DOCUMENT_ROOT], 'dol_url_root' => ['main' => '']];
        $conf->syslog = (object) [];

        $langs = new \Translate('', $conf);
        $langs->setDefaultLang('en_US');
        $langs->loadLangs(['main']); // 'stocks'/'errors' must be loaded by the code under test itself

        $hookmanager = $this->hooks = new StubHookManager($db);
        $action = '';
        $mysoc = null;

        $user = $this->user = new \User($db);
        $user->id = 1;
        $user->login = 'sqe_tester';
        $user->admin = 1;
    }

    /** New movement object (real MouvementStock; trigger dispatch neutralised unless a test opts in). */
    protected function newMovement(): TestableMouvementStock
    {
        $m = new TestableMouvementStock($this->db);
        $m->triggerResult = 0;
        return $m;
    }

    /** Enable a Dolibarr module for this test (e.g. 'productbatch'). */
    protected function enableModule(string $name): void
    {
        global $conf;
        $conf->modules[$name] = $name;
        if ($name === 'productbatch') {
            $conf->productbatch->enabled = 1;
        }
    }

    /** Give the test user exactly these rights, e.g. ['stock' => ['lire', 'creer']]. */
    protected function grantRights(array $rights): void
    {
        $this->user->admin = 0;
        $this->user->rights = new \stdClass();
        foreach ($rights as $module => $perms) {
            $this->user->rights->$module = new \stdClass();
            foreach ($perms as $p) {
                $this->user->rights->$module->$p = 1;
            }
        }
    }

    /** Script the lot/batch details that Productbatch::findAll() returns for a stock line. */
    protected function givenBatchDetail(int $stockLineId, array $lots): void
    {
        $rows = [];
        $i = 1;
        foreach ($lots as $batch => $qty) {
            $rows[] = ['rowid' => 500 + $i++, 'tms' => null, 'fk_product_stock' => $stockLineId, 'oldsellby' => null,
                'oldeatby' => null, 'batch' => (string) $batch, 'qty' => $qty, 'import_key' => null, 'lotid' => null, 'eatby' => null, 'sellby' => null, 'date_entree' => null];
        }
        $this->db->on('/FROM llx_product_batch as t.*fk_product_stock\s*=\s*' . $stockLineId . '\b/i', $rows);
    }

    /** Script the "does a product_stock line already exist" lookup done by _create(). */
    protected function givenStockLine(int $warehouseId, int $productId, ?float $real, int $rowid = 901): void
    {
        $rows = $real === null ? [] : [['rowid' => $rowid, 'reel' => $real]];
        $this->db->on('/^SELECT rowid, reel FROM llx_product_stock WHERE fk_entrepot = ' . $warehouseId . ' AND fk_product = ' . $productId . '$/', $rows);
    }

    protected function setConst(string $name, $value): void
    {
        global $conf;
        $conf->global->$name = $value;
    }

    /**
     * Script the rows Product::fetch() and Product::load_stock() need.
     * @param int   $type        0 = physical product, 1 = service
     * @param int   $statusBatch 0 = no lot, 1 = lot, 2 = serial number
     * @param array $warehouses  [warehouseId => realQty]
     */
    protected function givenProduct(int $id = 1, int $type = 0, float $stock = 0, float $pmp = 0, int $statusBatch = 0, array $warehouses = []): void
    {
        $this->db->on('/FROM llx_product as p\b.*WHERE.*p\.rowid = ' . $id . '\b/i', [[
            'rowid' => $id, 'ref' => 'SQE-P' . $id, 'ref_ext' => '', 'label' => 'SQE product ' . $id,
            'description' => '', 'url' => null, 'note_public' => '', 'note' => '', 'note_private' => '',
            'customcode' => '', 'fk_country' => null, 'fk_state' => null, 'lifetime' => null, 'qc_frequency' => null,
            'price' => 0, 'price_ttc' => 0, 'price_min' => 0, 'price_min_ttc' => 0, 'price_base_type' => 'HT',
            'cost_price' => 0, 'default_vat_code' => null, 'tva_tx' => 0, 'recuperableonly' => 0,
            'tva_npr' => 0, 'localtax1_tx' => 0, 'localtax2_tx' => 0, 'localtax1_type' => '0', 'localtax2_type' => '0',
            'tosell' => 1, 'tobuy' => 1, 'tobatch' => $statusBatch, 'sell_or_eat_by_mandatory' => 0,
            'batch_mask' => '', 'fk_product_type' => $type, 'duration' => '', 'fk_default_warehouse' => null,
            'fk_default_workstation' => null, 'seuil_stock_alerte' => null, 'desiredstock' => null,
            'canvas' => '', 'net_measure' => null, 'net_measure_units' => null, 'weight' => null,
            'weight_units' => null, 'length' => null, 'length_units' => null, 'width' => null, 'width_units' => null,
            'height' => null, 'height_units' => null, 'surface' => null, 'surface_units' => null,
            'volume' => null, 'volume_units' => null, 'barcode' => null, 'fk_barcode_type' => null,
            'accountancy_code_buy' => '', 'accountancy_code_buy_intra' => '', 'accountancy_code_buy_export' => '',
            'accountancy_code_sell' => '', 'accountancy_code_sell_intra' => '', 'accountancy_code_sell_export' => '',
            'fk_unit' => null, 'entity' => 1, 'datec' => '2026-01-01 00:00:00', 'tms' => '2026-01-01 00:00:00',
            'import_key' => null, 'pmp' => $pmp, 'stock' => $stock, 'model_pdf' => '', 'fk_price_expression' => null,
            'price_autogen' => 0, 'fk_project' => null, 'mandatory_period' => 0, 'last_main_doc' => null,
            'stockable_product' => 1, 'finished' => null, 'fk_default_bom' => null,
            'packaging' => null, 'price_label' => null,
        ]]);

        $rows = [];
        foreach ($warehouses as $wid => $real) {
            $rows[] = ['rowid' => 900 + $wid, 'reel' => $real, 'fk_entrepot' => $wid];
        }
        $this->db->on('/FROM llx_product_stock as ps.*fk_product = ' . $id . '\b/i', $rows);
    }
}

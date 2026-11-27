<?php
/**
 * PHPUnit bootstrap — loads the REAL Dolibarr 20.0.0 classes under test
 * (baseline commit 697bf01970740a3339cd99cf055b4428fc5e051c, cloned into ./dolibarr-src)
 * without a web server or database.
 *
 * It recreates only the global objects that the stock-movement code reads:
 *   $conf (configuration + enabled modules), $langs (translations),
 *   $hookmanager (hooks), $db (replaced by ScriptedDB), $user.
 *
 * Owner: 24i-3029 (Member 1)
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$root = realpath(__DIR__ . '/../../../dolibarr-src/htdocs');
if ($root === false) {
    fwrite(STDERR, "dolibarr-src/ not found. Run: bash scripts/get-dolibarr-src.sh\n");
    exit(1);
}

// Constants normally defined by filefunc.inc.php / conf.php
define('DOL_DOCUMENT_ROOT', $root);
define('DOL_DATA_ROOT', sys_get_temp_dir() . '/sqe-dolibarr-documents');
define('DOL_URL_ROOT', '');
define('DOL_MAIN_URL_ROOT', 'http://localhost');
define('MAIN_DB_PREFIX', 'llx_');
define('DOL_CLASS_PATH', 'class/');
define('NOREQUIREDB', 1);
define('NOREQUIRESOC', 1);
define('NOREQUIRETRAN', 1);
if (!defined('DOL_VERSION')) {
    define('DOL_VERSION', '20.0.0');
}
@mkdir(DOL_DATA_ROOT, 0777, true);

require_once DOL_DOCUMENT_ROOT . '/core/lib/functions.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/security.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/conf.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/translate.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/hookmanager.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

// Classes under test
require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT . '/product/stock/class/mouvementstock.class.php';
require_once DOL_DOCUMENT_ROOT . '/product/stock/class/entrepot.class.php';

// Test support (must come after the classes it extends)
require_once __DIR__ . '/support/ScriptedDB.php';
require_once __DIR__ . '/support/DolibarrTestCase.php';

// REST API classes (Restler RestException + DolibarrApiAccess + the endpoint under test).
// api_access.class.php registers Restler's AutoLoader, which UNREGISTERS every other autoloader
// (incl. Composer's, which PHPUnit needs). We snapshot the loaders and restore them afterwards;
// the Restler classes we need are required explicitly by api_access.class.php, so nothing is lost.
$sqeLoaders = spl_autoload_functions();
require_once DOL_DOCUMENT_ROOT . '/api/class/api.class.php';
require_once DOL_DOCUMENT_ROOT . '/api/class/api_access.class.php';
require_once DOL_DOCUMENT_ROOT . '/product/stock/class/api_stockmovements.class.php';
foreach (spl_autoload_functions() as $l) {
    spl_autoload_unregister($l);
}
foreach ($sqeLoaders as $l) {
    spl_autoload_register($l);
}
unset($sqeLoaders, $l);
// Well-behaved PSR-4 loader limited to the Luracast\Restler namespace (replaces Restler's global one)
spl_autoload_register(static function (string $class): void {
    $prefix = 'Luracast\\Restler\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = DOL_DOCUMENT_ROOT . '/includes/restler/framework/Luracast/Restler/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

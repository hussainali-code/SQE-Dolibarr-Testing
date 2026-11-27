<?php
/**
 * setup-dolibarr.php — one-time configuration of a fresh Dolibarr container.
 *
 * Replaces the manual "first-time setup" clicks so the baseline is reproducible:
 *   1. Enables the modules we test: Products, Stocks, REST API.
 *   2. Disables negative stock (STOCK_ALLOW_NEGATIVE_TRANSFER = 0)  -> needed for BR-2.
 *   3. Gives the admin user an API key.
 *   4. Creates the second role "operator" (Warehouse Clerk) with limited rights + API key.
 *
 * It runs INSIDE the web container with Dolibarr's own PHP functions, so nothing is
 * written to the database by hand. Called by scripts/setup.sh — do not run it directly.
 *
 * Output: KEY=VALUE lines (prefixed with "ENV:") that setup.sh copies into .env.
 */

if (php_sapi_name() !== 'cli') {
	echo "CLI only\n";
	exit(1);
}

require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';

$adminLogin    = getenv('DOLI_ADMIN_LOGIN') ?: 'admin';
$operatorLogin = 'operator';
$operatorPass  = 'Operator@12345';

// Dolibarr functions expect a global $user (the person doing the change).
$user = new User($db);
if ($user->fetch(0, $adminLogin) <= 0) {
	echo "ERROR: admin user '$adminLogin' not found — is the install finished?\n";
	exit(1);
}
$user->getrights();

// ── 1. Modules ──────────────────────────────────────────────────────────────
foreach (array('modProduct', 'modStock', 'modApi') as $module) {
	$res = activateModule($module);
	if (!empty($res['errors'])) {
		echo "ERROR enabling $module: ".implode(', ', $res['errors'])."\n";
		exit(1);
	}
	echo "Module enabled: $module\n";
}

// ── 2. Business-rule configuration ───────────────────────────────────────────
// 0 = a stock decrease bigger than the stock in the warehouse must be refused.
dolibarr_set_const($db, 'STOCK_ALLOW_NEGATIVE_TRANSFER', '0', 'chaine', 0, '', $conf->entity);
echo "STOCK_ALLOW_NEGATIVE_TRANSFER = 0\n";

// ── 3. Admin API key ─────────────────────────────────────────────────────────
// Re-fetch so the user object is fresh, then store a new random key.
$user->fetch(0, $adminLogin);
$user->api_key = getRandomPassword(true);
if ($user->update($user) < 0) {
	echo "ERROR setting admin api key: ".$user->error."\n";
	exit(1);
}
echo "ENV:DOLAPIKEY=".$user->api_key."\n";

// ── 4. Second role: Warehouse Clerk ("operator") ─────────────────────────────
// Rights given (ids come from core/modules/modProduct.class.php and modStock.class.php):
//   31   Products: read
//   1001 Stocks: read warehouses/stock
//   1004 Stocks: read stock movements
//   1005 Stocks: create/modify stock movements
// NOT given: 1002 create/modify warehouses, 1003 delete warehouses, any admin right.
$operator = new User($db);
if ($operator->fetch(0, $operatorLogin) <= 0) {
	$operator->login     = $operatorLogin;
	$operator->lastname  = 'Clerk';
	$operator->firstname = 'Warehouse';
	$operator->admin     = 0;
	$operator->statut    = 1;
	$operator->status    = 1;
	$id = $operator->create($user);
	if ($id <= 0) {
		echo "ERROR creating operator: ".$operator->error."\n";
		exit(1);
	}
	$operator->fetch($id);
	$operator->setPassword($user, $operatorPass);
	echo "User created: $operatorLogin\n";
}
foreach (array(31, 1001, 1004, 1005) as $rightId) {
	$operator->addrights($rightId);
}
$operator->fetch($operator->id);
$operator->api_key = getRandomPassword(true);
$operator->update($user);
echo "ENV:DOLAPIKEY_OPERATOR=".$operator->api_key."\n";

echo "Setup complete.\n";

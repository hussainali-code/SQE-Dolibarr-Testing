<?php
/**
 * Input guards, extension hooks and failure handling of MouvementStock::_create()
 * (shared by WF1 and WF2).
 *
 * Requirements: FR-05 (reject invalid product / warehouse), FR-07 (atomic: nothing persisted on failure)
 * Techniques: EP (valid/invalid classes, one invalid value per test), BVA on ids (0 / 1),
 *             fault injection through the ScriptedDB test double
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use SQE\Tests\Unit\Support\DolibarrTestCase;

#[CoversMethod(\MouvementStock::class, '_create')]
final class MovementGuardsTest extends DolibarrTestCase
{
    // ------------------------------------------------------------------ EP + BVA on identifiers

    public static function invalidIds(): array
    {
        return [
            'UT-40 product id 0 (just below min 1)'   => [0, 1],
            'UT-41 product id -1 (negative class)'    => [-1, 1],
            'UT-42 warehouse id 0 (just below min 1)' => [1, 0],
            'UT-43 warehouse id -3 (negative class)'  => [1, -3],
        ];
    }

    #[DataProvider('invalidIds')]
    #[TestDox('FR-05 EP/BVA: $_dataName -> returns 0 and touches no table')]
    public function testInvalidIdsReturnZero(int $productId, int $warehouseId): void
    {
        $this->givenProduct(1, 0, 10, 0, 0, [1 => 10]);
        $this->assertSame(0, $this->newMovement()->_create($this->user, $productId, $warehouseId, 5, 3));
        $this->assertSame([], $this->db->log, 'no query may run for invalid ids');
    }

    #[TestDox('UT-44 FR-05 BVA: product id 1 and warehouse id 1 (exactly at minimum) are accepted')]
    public function testMinimumIdsAccepted(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->assertGreaterThan(0, $this->newMovement()->_create($this->user, 1, 1, 5, 3));
    }

    #[TestDox('UT-45 FR-05: unknown product id (not in llx_product) returns 0 without opening a transaction')]
    public function testUnknownProductReturnsZero(): void
    {
        // no givenProduct(): Product::fetch() finds nothing
        $this->assertSame(0, $this->newMovement()->_create($this->user, 999, 1, 5, 3));
        $this->assertCount(0, $this->db->queriesMatching('/^(INSERT|UPDATE|DELETE)/'));
        $this->assertSame(0, $this->db->commits + $this->db->rollbacks);
    }

    #[TestDox('UT-46 FR-05: SQL error while loading the product returns -1')]
    public function testProductFetchErrorReturnsMinusOne(): void
    {
        $this->db->on('/FROM llx_product as p\b/', false);
        $this->expectOutputRegex('/Failed to fetch product/');
        $this->assertSame(-1, $this->newMovement()->_create($this->user, 1, 1, 5, 3));
    }

    public static function badDates(): array
    {
        return [
            'UT-47 eat-by -1'  => [-1, '', 'ErrorBadValueForParameterEatBy'],
            'UT-48 sell-by -1' => ['', -1, 'ErrorBadValueForParameterSellBy'],
        ];
    }

    #[DataProvider('badDates')]
    #[TestDox('FR-05 EP: $_dataName (negative timestamp) is rejected with -1')]
    public function testNegativeDatesRejected($eatby, $sellby, string $error): void
    {
        $m = $this->newMovement();
        $this->assertSame(-1, $m->_create($this->user, 1, 1, 5, 3, 0, '', '', '', $eatby, $sellby));
        $this->assertContains($error, $m->errors);
    }

    #[TestDox('UT-49 FR-05 BVA: eat-by/sell-by = 0 (boundary) are accepted')]
    public function testZeroDatesAccepted(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->assertGreaterThan(0, $this->newMovement()->_create($this->user, 1, 1, 5, 3, 0, '', '', '', 0, 0));
    }

    // ------------------------------------------------------------------ hooks

    #[TestDox('UT-50 hook returning <0 aborts the movement and returns the hook code')]
    public function testHookErrorAborts(): void
    {
        $this->hooks->nextResult = -3;
        $this->assertSame(-3, $this->newMovement()->_create($this->user, 1, 1, 5, 3));
        $this->assertSame([], $this->db->log);
    }

    #[TestDox('UT-51 hook returning <0 with a message prints it and still aborts')]
    public function testHookErrorWithMessage(): void
    {
        $this->hooks->nextResult = -1;
        $this->hooks->nextResPrint = 'Blocked by module';
        ob_start();
        $r = $this->newMovement()->_create($this->user, 1, 1, 5, 3);
        $out = ob_get_clean();
        $this->assertSame(-1, $r);
        $this->assertStringContainsString('Blocked by module', $out);
    }

    #[TestDox('UT-52 hook returning >0 replaces standard processing (nothing written)')]
    public function testHookReplacesProcessing(): void
    {
        $this->hooks->nextResult = 1;
        $this->assertSame(1, $this->newMovement()->_create($this->user, 1, 1, 5, 3));
        $this->assertSame([], $this->db->log);
    }

    // ------------------------------------------------------------------ fault injection (atomicity)

    public static function failingStatements(): array
    {
        return [
            'UT-53 journal INSERT fails'       => ['/^INSERT INTO llx_stock_mouvement/'],
            'UT-54 stock line SELECT fails'    => ['/^SELECT rowid, reel FROM llx_product_stock/'],
            'UT-55 stock line UPDATE fails'    => ['/^UPDATE llx_product_stock SET/'],
            'UT-56 AWP UPDATE fails'           => ['/^UPDATE llx_product as p SET pmp/'],
        ];
    }

    #[DataProvider('failingStatements')]
    #[TestDox('FR-07 atomicity: $_dataName -> -6 and transaction rolled back')]
    public function testDatabaseFailureRollsBack(string $failing): void
    {
        $this->givenProduct(1, 0, 10, 0, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
        $this->db->on($failing, false);

        $m = $this->newMovement();
        $this->assertSame(-6, $m->livraison($this->user, 1, 1, 4));
        $this->assertSame(1, $this->db->rollbacks);
        $this->assertSame(0, $this->db->commits);
        $this->assertNotEmpty($m->errors);
    }

    #[TestDox('UT-57 FR-07: INSERT of a NEW stock line fails -> -6, rollback')]
    public function testNewStockLineInsertFails(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->db->on('/^INSERT INTO llx_product_stock/', false);
        $this->assertSame(-6, $this->newMovement()->reception($this->user, 1, 1, 4));
        $this->assertSame(1, $this->db->rollbacks);
    }

    #[TestDox('UT-58 FR-07: a failing STOCK_MOVEMENT trigger rolls the movement back (-6)')]
    public function testTriggerFailureRollsBack(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $m = $this->newMovement();
        $m->triggerResult = -1;
        $this->assertSame(-6, $m->reception($this->user, 1, 1, 4));
        $this->assertSame(1, $this->db->rollbacks);
    }

    #[TestDox('UT-59 real trigger dispatch (no trigger module enabled) succeeds')]
    public function testRealTriggerDispatch(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $m = $this->newMovement();
        $m->triggerResult = null; // run real CommonObject::call_trigger()
        $this->assertGreaterThan(0, $m->reception($this->user, 1, 1, 4));
    }

    // ------------------------------------------------------------------ kits (sub-products)

    #[TestDox('UT-60 kits: with PRODUIT_SOUSPRODUITS on, sub-product movements are generated (none defined => OK)')]
    public function testSubProductsProcessed(): void
    {
        $this->setConst('PRODUIT_SOUSPRODUITS', 1);
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->assertGreaterThan(0, $this->newMovement()->reception($this->user, 1, 1, 4));
        $this->assertNotEmpty($this->db->queriesMatching('/llx_product_association/'));
    }

    #[TestDox('UT-61 kits: INDEPENDANT_SUBPRODUCT_STOCK=1 skips sub-product movements')]
    public function testIndependentSubProductStock(): void
    {
        $this->setConst('PRODUIT_SOUSPRODUITS', 1);
        $this->setConst('INDEPENDANT_SUBPRODUCT_STOCK', 1);
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->reception($this->user, 1, 1, 4);
        $this->assertCount(0, $this->db->queriesMatching('/llx_product_association/'));
    }

    #[TestDox('UT-62 kits: disablestockchangeforsubproduct=1 skips sub-product movements')]
    public function testDisableSubProductChange(): void
    {
        $this->setConst('PRODUIT_SOUSPRODUITS', 1);
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->_create($this->user, 1, 1, 4, 3, 0, '', '', '', '', '', '', false, 0, 1);
        $this->assertCount(0, $this->db->queriesMatching('/llx_product_association/'));
    }

    #[TestDox('UT-63 kits: failure while reading sub-products makes the movement fail (-6)')]
    public function testSubProductFailure(): void
    {
        $this->setConst('PRODUIT_SOUSPRODUITS', 1);
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->db->on('/llx_product_association/', false);
        $this->assertSame(-6, $this->newMovement()->reception($this->user, 1, 1, 4));
    }
}

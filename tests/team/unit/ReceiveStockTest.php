<?php
/**
 * WF1 — Receive Stock : unit tests of the REAL Dolibarr code
 *   MouvementStock::reception()  ->  MouvementStock::_create()  (type 3 = stock increase)
 *
 * Requirements: FR-01, FR-02, FR-03, FR-05   Business rules: BR-3 (state of stock line)
 * Techniques: EP, BVA, state transition, statement/branch coverage
 *
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use SQE\Tests\Unit\Support\DolibarrTestCase;

#[CoversMethod(\MouvementStock::class, 'reception')]
#[CoversMethod(\MouvementStock::class, '_create')]
final class ReceiveStockTest extends DolibarrTestCase
{
    #[TestDox('UT-01 FR-01/BR-3 NONE->POSITIVE: first receipt of 25 creates the stock line with reel=25')]
    public function testFirstReceiptCreatesStockLine(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);   // no stock line yet in any warehouse
        $this->givenStockLine(1, 1, null);        // state NONE

        $id = $this->newMovement()->reception($this->user, 1, 1, 25, 0, 'GRN-001');

        $this->assertGreaterThan(0, $id, 'reception must return the new movement id');
        $this->assertCount(1, $this->db->queriesMatching('/^INSERT INTO llx_product_stock \(reel, fk_entrepot, fk_product\) VALUES \(25, 1, 1\)$/'));
        $this->assertCount(0, $this->db->queriesMatching('/^UPDATE llx_product_stock/'), 'must INSERT, not UPDATE, when no line exists');
        $this->assertSame(1, $this->db->commits);
        $this->assertSame(0, $this->db->rollbacks);
    }

    #[TestDox('UT-02 FR-01/BR-3 POSITIVE->POSITIVE: receipt of 15 on a line holding 40 updates reel to 55')]
    public function testReceiptOnExistingLineAddsQuantity(): void
    {
        $this->givenProduct(1, 0, 40, 0, 0, [1 => 40]);
        $this->givenStockLine(1, 1, 40);

        $id = $this->newMovement()->reception($this->user, 1, 1, 15, 0, 'GRN-002');

        $this->assertGreaterThan(0, $id);
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product_stock SET reel = 55 WHERE fk_entrepot = 1 AND fk_product = 1$/'));
    }

    #[TestDox('UT-03 FR-02: receipt is journaled in llx_stock_mouvement with type 3, +qty, user, label')]
    public function testReceiptIsJournaled(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->user->id = 7;

        $this->newMovement()->reception($this->user, 1, 1, 12, 0, 'GRN-003');

        $insert = $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/');
        $this->assertCount(1, $insert);
        // value=12, type_mouvement=3, fk_user_author=7, label='GRN-003'
        $this->assertMatchesRegularExpression("/, 1, 12, 3, 7, 'GRN-003', null, 0, 0, '', 0\)$/", $insert[0]);
    }

    /**
     * FR-03 Average Weighted Price (AWP / PMP) after a receipt.
     * newAWP = (oldQty*oldAWP + qty*price) / (oldQty + qty)  — oldQty < 0 is treated as 0.
     */
    public static function awpProvider(): array
    {
        return [
            // label                         oldStock oldPmp qty price expectedPmp
            'UT-04 first price sets AWP'      => [0,   0,  10, 8,   8],
            'UT-05 weighted average'          => [10,  8,  10, 12,  10],
            'UT-06 negative old stock as 0'   => [-5,  8,  10, 12,  12],
            'UT-07 zero price keeps old AWP'  => [10,  8,  10, 0,   8],
        ];
    }

    #[DataProvider('awpProvider')]
    #[TestDox('FR-03 AWP: old stock $oldStock @ $oldPmp + $qty @ $price => AWP $expected')]
    public function testAverageWeightedPriceAfterReceipt(float $oldStock, float $oldPmp, float $qty, float $price, float $expected): void
    {
        $this->givenProduct(1, 0, $oldStock, $oldPmp, 0, [1 => $oldStock]);
        $this->givenStockLine(1, 1, $oldStock);

        $id = $this->newMovement()->reception($this->user, 1, 1, $qty, $price, 'AWP');

        $this->assertGreaterThan(0, $id);
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = ' . preg_quote((string) $expected, '/') . ',/'));
    }

    #[TestDox('UT-08 FR-03: zero entry price still updates AWP for supplier receptions when STOCK_UPDATE_AWP_EVEN_WHEN_ENTRY_PRICE_IS_NULL=1')]
    public function testZeroPriceSupplierReceptionUpdatesAwpWhenOptionOn(): void
    {
        $this->setConst('STOCK_UPDATE_AWP_EVEN_WHEN_ENTRY_PRICE_IS_NULL', 1);
        $this->givenProduct(1, 0, 10, 8, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);

        $m = $this->newMovement();
        $m->setOrigin('order_supplier', 33);
        $m->reception($this->user, 1, 1, 10, 0, 'Free goods');

        // (10*8 + 10*0) / 20 = 4
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = 4,/'));
    }

    #[TestDox('UT-09 FR-03: zero price with option ON but non-supplier origin keeps old AWP')]
    public function testZeroPriceNonSupplierKeepsAwp(): void
    {
        $this->setConst('STOCK_UPDATE_AWP_EVEN_WHEN_ENTRY_PRICE_IS_NULL', 1);
        $this->givenProduct(1, 0, 10, 8, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);

        $m = $this->newMovement();
        $m->setOrigin('commande', 33);
        $m->reception($this->user, 1, 1, 10, 0, 'Customer return');

        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = 8,/'));
    }

    #[TestDox('UT-10 FR-01 type 0 (transfer IN) also recalculates AWP like a receipt')]
    public function testTransferInRecalculatesAwp(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);

        $this->newMovement()->_create($this->user, 1, 1, 5, 0, 6, 'Transfer in');

        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = 6,/'));
    }

    #[TestDox('UT-11 FR-02: forced movement date and inventory code are stored')]
    public function testForcedDateAndInventoryCode(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $when = dol_mktime(10, 0, 0, 11, 1, 2026);

        $this->newMovement()->reception($this->user, 1, 1, 3, 0, 'Dated', '', '', '', $when, 0, 'INV-2026-11');

        $insert = $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0];
        $this->assertStringContainsString("VALUES ('2026-11-01 10:00:00'", $insert);
        $this->assertStringContainsString("'INV-2026-11'", $insert);
    }

    #[TestDox('UT-12 FR-01: origin "project" is moved into fk_projet, other origins are kept as origin')]
    public function testOriginProjectMapping(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $m = $this->newMovement();
        $m->setOrigin('project', 44);
        $m->reception($this->user, 1, 1, 2, 0, 'For project');
        $this->assertStringEndsWith(", 0, '', 44)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);

        $this->db->log = [];
        $m2 = $this->newMovement();
        $m2->setOrigin('order_supplier', 55);
        $m2->reception($this->user, 1, 1, 2, 0, 'From PO');
        $this->assertStringEndsWith(", 55, 'order_supplier', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);

        $this->db->log = [];
        $m3 = $this->newMovement();
        $m3->fk_project = 9;
        $m3->setOrigin('project', 44);
        $m3->reception($this->user, 1, 1, 2, 0, 'Project already set');
        $this->assertStringEndsWith(", 44, 'project', 9)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    #[TestDox('UT-13 FR-01: donotcleanemptylines=1 skips the clean-up DELETE')]
    public function testDoNotCleanEmptyLines(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->reception($this->user, 1, 1, 2, 0, 'x', '', '', '', '', 0, '', 1);
        $this->assertCount(0, $this->db->queriesMatching('/^DELETE FROM llx_product_stock/'));
    }
}

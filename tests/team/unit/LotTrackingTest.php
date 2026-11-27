<?php
/**
 * Lot / serial-number branches of MouvementStock::_create() (module "productbatch").
 * These branches belong to the same function as BR-1/BR-2, so they are inside the
 * 100 % branch-coverage scope of the critical module.
 *
 * Requirements: FR-07 (lot-level sufficiency), FR-12 (lot dates consistent)
 * Techniques: EP, decision table (lot found / dates in table / dates provided), branch coverage
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use SQE\Tests\Unit\Support\DolibarrTestCase;

#[CoversMethod(\MouvementStock::class, '_create')]
#[CoversMethod(\MouvementStock::class, 'livraison')]
#[CoversMethod(\MouvementStock::class, 'reception')]
final class LotTrackingTest extends DolibarrTestCase
{
    private const LOT_SQL = "/^SELECT pb.rowid, pb.batch, pb.eatby, pb.sellby FROM llx_product_lot as pb WHERE pb.fk_product = 1 AND pb.batch = 'L1'$/";

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableModule('productbatch');
    }

    private function lotProduct(array $warehouses = [], int $statusBatch = 1): void
    {
        $this->givenProduct(1, 0, array_sum($warehouses), 0, $statusBatch, $warehouses);
    }

    private function lotRow(?string $eatby, ?string $sellby): void
    {
        $this->db->on(self::LOT_SQL, [['rowid' => 77, 'batch' => 'L1', 'eatby' => $eatby, 'sellby' => $sellby]]);
        // Productlot::fetch(77) used when the lot must be updated
        $this->db->on('/FROM llx_product_lot as t WHERE t.rowid = 77$/', [[
            'rowid' => 77, 'entity' => 1, 'fk_product' => 1, 'batch' => 'L1', 'eatby' => $eatby, 'sellby' => $sellby,
            'eol_date' => null, 'manufacturing_date' => null, 'scrapping_date' => null, 'qc_frequency' => null,
            'lifetime' => null, 'model_pdf' => null, 'last_main_doc' => null, 'datec' => '2026-01-01 00:00:00',
            'tms' => '2026-01-01 00:00:00', 'fk_user_creat' => 1, 'fk_user_modif' => null, 'import_key' => null,
            'note_public' => '', 'note_private' => '',
        ]]);
    }

    private static function ts(int $y, int $m, int $d): int
    {
        return dol_mktime(0, 0, 0, $m, $d, $y);
    }

    #[TestDox('UT-70 product requiring lot but no lot given -> -2, rollback')]
    public function testLotRequired(): void
    {
        $this->lotProduct();
        $m = $this->newMovement();
        $this->assertSame(-2, $m->reception($this->user, 1, 1, 5, 0, 'no lot'));
        $this->assertSame(1, $this->db->rollbacks);
        $this->assertNotEmpty($m->errors);
    }

    #[TestDox('UT-71 skip_batch=true bypasses lot rules (and livraison/reception compute skip_batch from module state)')]
    public function testSkipBatch(): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, null);
        $this->assertGreaterThan(0, $this->newMovement()->_create($this->user, 1, 1, 5, 3, 0, '', '', '', '', '', '', true));
    }

    #[TestDox('UT-72 SQL error while reading lots -> -1')]
    public function testLotLookupError(): void
    {
        $this->lotProduct();
        $this->db->on(self::LOT_SQL, false);
        $this->expectOutputRegex('/Error/');
        $this->assertSame(-1, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1'));
    }

    #[TestDox('UT-73 new lot is created in llx_product_lot on first receipt')]
    public function testNewLotCreated(): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, null);
        $m = $this->newMovement();
        $this->assertGreaterThan(0, $m->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1'));
        $this->assertCount(1, $this->db->queriesMatching('/^INSERT INTO llx_product_lot/'));
        // real createBatch(): lot not yet in llx_product_batch for this stock line => INSERT with qty 5
        $this->assertCount(1, $this->db->queriesMatching('/^INSERT INTO llx_product_batch .*VALUES \\( ?\\d+, ?.*5/'));
    }

    /**
     * Covers the two "origin set" ternaries (lines 395-396). Note: Productlot::create() does NOT persist
     * origin/origin_id, so the value is not observable => mutants on these ternaries are EQUIVALENT
     * (documented in docs/mutation/surviving-mutants.md).
     */
    #[TestDox('UT-73b new lot created from a supplier order (origin set) is created normally')]
    public function testNewLotKeepsOrigin(): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, null);
        $m = $this->newMovement();
        $m->setOrigin('order_supplier', 31);
        $this->assertGreaterThan(0, $m->reception($this->user, 1, 1, 5, 0, 'PO', '', '', 'L1'));
        $this->assertCount(1, $this->db->queriesMatching("/^INSERT INTO llx_product_lot.*'L1'/"));
        $this->assertStringEndsWith(", 31, 'order_supplier', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    #[TestDox('UT-74 creating the new lot fails -> -4')]
    public function testNewLotCreateFails(): void
    {
        $this->lotProduct();
        $this->db->on('/^INSERT INTO llx_product_lot/', false);
        $this->assertSame(-4, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1'));
    }

    /**
     * Decision table for lot dates (same logic for eat-by and sell-by):
     *  table date | provided date | result
     *  set        | same          | continue
     *  set        | different     | -3 (reject)
     *  set        | none          | take table value
     *  none       | given         | update lot (fail => -5)
     *  none       | none          | nothing
     */
    public static function lotDates(): array
    {
        $d = self::ts(2027, 1, 15);
        $other = self::ts(2027, 2, 1);
        return [
            'UT-75 eatby same'          => ['2027-01-15 00:00:00', null, $d, '', true],
            'UT-76 eatby different'     => ['2027-01-15 00:00:00', null, $other, '', -3],
            'UT-77 eatby from table'    => ['2027-01-15 00:00:00', null, '', '', true],
            'UT-78 eatby update lot'    => [null, null, $d, '', true],
            'UT-79 no dates anywhere'   => [null, null, '', '', true],
            'UT-80 sellby same'         => [null, '2027-01-15 00:00:00', '', $d, true],
            'UT-81 sellby different'    => [null, '2027-01-15 00:00:00', '', $other, -3],
            'UT-82 sellby from table'   => [null, '2027-01-15 00:00:00', '', '', true],
            'UT-83 sellby update lot'   => [null, null, '', $d, true],
        ];
    }

    #[DataProvider('lotDates')]
    #[TestDox('Lot dates decision table: $_dataName')]
    public function testLotDates(?string $tableEat, ?string $tableSell, $eatby, $sellby, $expected): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, null);
        $this->lotRow($tableEat, $tableSell);
        $m = $this->newMovement();

        $r = $m->reception($this->user, 1, 1, 5, 0, 'x', $eatby, $sellby, 'L1');

        if ($expected === true) {
            $this->assertGreaterThan(0, $r);
        } else {
            $this->assertSame($expected, $r);
            $this->assertSame(1, $this->db->rollbacks);
        }
    }

    public static function lotUpdateFails(): array
    {
        return [
            'UT-84 eat-by update fails'  => [true],
            'UT-85 sell-by update fails' => [false],
        ];
    }

    #[DataProvider('lotUpdateFails')]
    #[TestDox('Lot update failure -> -5: $_dataName')]
    public function testLotUpdateFails(bool $eat): void
    {
        $this->lotProduct();
        $this->lotRow(null, null);
        $this->db->on('/^UPDATE llx_product_lot/', false);
        $d = self::ts(2027, 1, 15);
        $r = $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', $eat ? $d : '', $eat ? '' : $d, 'L1');
        $this->assertSame(-5, $r);
    }

    // ------------------------------------------------------------------ BR-1 at lot level

    public static function lotSufficiency(): array
    {
        // warehouse 1 holds lot L0 = 50 and lot L1 = 8
        return [
            'UT-86 lot L1 qty 7 (below)'   => [7, true],
            'UT-87 lot L1 qty 8 (at)'      => [8, true],
            'UT-88 lot L1 qty 9 (above)'   => [9, false],
        ];
    }

    #[DataProvider('lotSufficiency')]
    #[TestDox('BR-1 BVA per lot: $_dataName')]
    public function testLotSufficiency(int $qty, bool $accepted): void
    {
        $this->lotProduct([1 => 58]);
        $this->givenBatchDetail(901, ['L0' => 50, 'L1' => 8]);
        $this->givenStockLine(1, 1, 58);
        $this->lotRow(null, null);
        $m = $this->newMovement();

        $r = $m->livraison($this->user, 1, 1, $qty, 0, 'x', '', '', '', 'L1');

        if ($accepted) {
            $this->assertGreaterThan(0, $r);
        } else {
            $this->assertSame(-8, $r);
            $this->assertNotEmpty($m->error);
        }
    }

    #[TestDox('UT-89 BR-1 lot not present in the warehouse -> -8')]
    public function testLotNotInWarehouse(): void
    {
        $this->lotProduct([1 => 50]);
        $this->givenBatchDetail(901, ['L0' => 50]);
        $this->lotRow(null, null);
        $this->assertSame(-8, $this->newMovement()->livraison($this->user, 1, 1, 1, 0, 'x', '', '', '', 'L1'));
    }

    #[TestDox('UT-90 BR-1 product has no stock line in that warehouse at all (lot product) -> -8')]
    public function testLotProductNoLineInWarehouse(): void
    {
        $this->lotProduct([2 => 50]);
        $this->givenBatchDetail(902, ['L1' => 50]);
        $this->lotRow(null, null);
        $this->assertSame(-8, $this->newMovement()->livraison($this->user, 1, 1, 1, 0, 'x', '', '', '', 'L1'));
    }

    // ------------------------------------------------------------------ product_batch detail update
    // (real private MouvementStock::createBatch() driven through the ScriptedDB)

    private function givenProductBatchRow(int $rowid, float $qty): void
    {
        $this->db->on('/FROM llx_product_batch as t .*WHERE t.rowid = ' . $rowid . '$/', [[
            'rowid' => $rowid, 'tms' => null, 'fk_product_stock' => 901, 'oldsellby' => null, 'oldeatby' => null,
            'batch' => 'L1', 'qty' => $qty, 'import_key' => null, 'fk_entrepot' => 1, 'fk_product' => 1,
            'eatby' => null, 'sellby' => null,
        ]]);
    }

    #[TestDox('UT-91 known product_batch id: that record is UPDATED (qty 5 + 5)')]
    public function testKnownBatchId(): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, 5);
        $this->lotRow(null, null);
        $this->givenProductBatchRow(345, 5);
        $this->assertGreaterThan(0, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1', '', 345));
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product_batch SET.* WHERE rowid=345$/'));
        $this->assertCount(0, $this->db->queriesMatching('/^INSERT INTO llx_product_batch/'));
    }

    #[TestDox('UT-92 known product_batch id vanished (-2) -> detail recreated on the existing stock line')]
    public function testVanishedBatchRecreated(): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, 5);
        $this->lotRow(null, null);
        // no row for 345 => createBatch() returns -2, stock line 901 exists => recreate
        $this->assertGreaterThan(0, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1', '', 345));
        $this->assertCount(1, $this->db->queriesMatching('/^INSERT INTO llx_product_batch/'));
    }

    #[TestDox('UT-93 known product_batch id vanished and no stock line id -> movement fails (-6)')]
    public function testVanishedBatchWithoutStockLine(): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, null);
        $this->lotRow(null, null);
        $this->db->insertIdFor['llx_product_stock'] = 0; // new stock line id unknown
        $this->assertSame(-6, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1', '', 345));
    }

    #[TestDox('UT-94 product_batch detail INSERT fails -> -6')]
    public function testCreateBatchFails(): void
    {
        $this->lotProduct();
        $this->givenStockLine(1, 1, 5);
        $this->lotRow(null, null);
        $this->db->on('/^INSERT INTO llx_product_batch/', false);
        $this->assertSame(-6, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1'));
    }

    #[TestDox('UT-95 force_update_batch on a product without lot management still writes product_batch')]
    public function testForceUpdateBatch(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, 5);
        $r = $this->newMovement()->_create($this->user, 1, 1, 5, 3, 0, '', '', '', '', '', 'L9', false, 0, 0, 0, true);
        $this->assertGreaterThan(0, $r);
        $this->assertCount(1, $this->db->queriesMatching("/^INSERT INTO llx_product_batch.*'L9'/"));
    }

    // ------------------------------------------------------------------ serial numbers (status_batch = 2)

    public static function serials(): array
    {
        return [
            'UT-96 serial count 1 -> OK'             => [5, 1, true],
            'UT-97 serial count 2 -> duplicate (-6)' => [5, 2, false],
        ];
    }

    #[DataProvider('serials')]
    #[TestDox('Serial uniqueness: $_dataName')]
    public function testSerialUniqueness(int $qty, int $count, bool $ok): void
    {
        $this->lotProduct([], 2);
        $this->givenStockLine(1, 1, null);
        $this->lotRow(null, null);
        $m = $this->newMovement();
        $this->db->on('/^SELECT sum\\(pb.qty\\) as cpt/', [['cpt' => $count]]);
        $r = $m->reception($this->user, 1, 1, $qty, 0, 'x', '', '', 'L1');
        $ok ? $this->assertGreaterThan(0, $r) : $this->assertSame(-6, $r);
    }

    #[TestDox('UT-98 serial product decrease does not run the uniqueness check')]
    public function testSerialDecreaseNoCheck(): void
    {
        $this->lotProduct([1 => 1], 2);
        $this->givenBatchDetail(901, ['L1' => 1]);
        $this->givenStockLine(1, 1, 1);
        $this->lotRow(null, null);
        $m = $this->newMovement();
        $this->db->on('/FROM llx_product_batch as t WHERE t.fk_product_stock = 901 AND batch = .L1./', [[
            'rowid' => 501, 'tms' => null, 'fk_product_stock' => 901, 'sellby' => null, 'eatby' => null,
            'batch' => 'L1', 'qty' => 1, 'import_key' => null,
        ]]);
        $this->assertGreaterThan(0, $m->livraison($this->user, 1, 1, 1, 0, 'x', '', '', '', 'L1'));
        $this->assertCount(0, $this->db->queriesMatching('/sum\\(pb.qty\\) as cpt/'), 'uniqueness check only on increase');
        $this->assertCount(1, $this->db->queriesMatching('/^DELETE FROM llx_product_batch WHERE rowid=501$/'), 'lot line emptied => deleted');
    }
}

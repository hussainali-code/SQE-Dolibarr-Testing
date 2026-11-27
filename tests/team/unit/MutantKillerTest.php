<?php
/**
 * Tests added AFTER the first mutation run (Infection, 206 surviving mutants) to kill the killable ones.
 * Each test names the mutant(s) it kills: M-<line>-<operator>. Full analysis:
 * docs/mutation/surviving-mutants.md
 *
 * Categories of survivors fixed here:
 *   WEAK ASSERTION  — the behaviour was executed but not checked strictly enough (exact SQL, messages,
 *                     rollback/commit calls, hook context)
 *   MISSING TEST    — an input class / configuration was never exercised (flags unset, dates with
 *                     hours, kits, string ids, existing stock without AWP, unknown product via API...)
 *
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit;

use Luracast\Restler\RestException;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\TestDox;
use SQE\Tests\Unit\Support\DolibarrTestCase;

#[CoversMethod(\MouvementStock::class, '_create')]
#[CoversMethod(\MouvementStock::class, 'livraison')]
#[CoversMethod(\MouvementStock::class, 'reception')]
#[CoversMethod(\Product::class, 'correct_stock')]
#[CoversMethod(\StockMovements::class, 'post')]
final class MutantKillerTest extends DolibarrTestCase
{
    /** statements of createBatch() (the clean-up DELETE also mentions llx_product_batch in a sub-query) */
    private const BATCH_WRITE = '/^(INSERT INTO|UPDATE|DELETE FROM) llx_product_batch|FROM llx_product_batch as t/';

    private const NOT_ENOUGH = "You don't have enough stock from your source warehouse and your setup does not allow negative stocks.";

    private function unsetConst(string $name): void
    {
        global $conf;
        unset($conf->global->$name);
    }

    // =============================================================== exact SQL (golden statements)

    #[TestDox('UT-130 golden SQL of a plain receipt with all defaults (kills M-191/855 default-value mutants, M-480..489 Concat/Cast)')]
    public function testGoldenReceiptStatements(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->db->insertIdFor['llx_stock_mouvement'] = 555;
        $this->db->insertIdFor['llx_product_stock'] = 901;
        $when = dol_mktime(9, 15, 0, 11, 20, 2026);

        $id = $this->newMovement()->reception($this->user, 1, 1, 7, 0, 'GRN-7', '', '', '', $when);

        $this->assertSame(555, $id, 'returns the id of the llx_stock_mouvement row (M-498)');
        $writes = array_values(array_filter($this->db->log, fn ($q) => !str_starts_with($q, 'SELECT')));
        $this->assertSame([
            "INSERT INTO llx_stock_mouvement( datem, fk_product, batch, eatby, sellby, fk_entrepot, value, type_mouvement, fk_user_author, label, inventorycode, price, fk_origin, origintype, fk_projet) VALUES ('2026-11-20 09:15:00', 1, null, null, null, 1, 7, 3, 1, 'GRN-7', null, 0, 0, '', 0)",
            'INSERT INTO llx_product_stock (reel, fk_entrepot, fk_product) VALUES (7, 1, 1)',
            'UPDATE llx_product as p SET pmp = 0, stock=(SELECT SUM(ps.reel) FROM llx_product_stock as ps WHERE ps.fk_product = p.rowid) WHERE rowid = 1',
            'DELETE FROM llx_product_stock WHERE reel = 0 AND rowid NOT IN (SELECT fk_product_stock FROM llx_product_batch as pb)',
        ], $writes);
        $this->assertContains('SELECT rowid, reel FROM llx_product_stock WHERE fk_entrepot = 1 AND fk_product = 1', $this->db->log);
        // defaults: no lot record looked up by id, no sub-product lookup
        $this->assertCount(0, $this->db->queriesMatching('/product_batch as t|product_association/'));
    }

    #[TestDox('UT-131 golden SQL of a lot receipt with eat-by, sell-by, inventory code and price (kills M-481..483 Concat/Ternary, M-488 CastFloat)')]
    public function testGoldenLotReceiptStatement(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->givenStockLine(1, 1, null);
        $eat = dol_mktime(0, 0, 0, 3, 1, 2027);
        $sell = dol_mktime(0, 0, 0, 2, 1, 2027);
        $when = dol_mktime(8, 0, 0, 11, 21, 2026);

        $this->newMovement()->_create($this->user, 1, 1, 4, 3, '12.50', 'Lot in', 'INV-9', $when, $eat, $sell, "L'1");

        $this->assertSame(
            "INSERT INTO llx_stock_mouvement( datem, fk_product, batch, eatby, sellby, fk_entrepot, value, type_mouvement, fk_user_author, label, inventorycode, price, fk_origin, origintype, fk_projet) VALUES ('2026-11-21 08:00:00', 1, 'L\\'1', '2027-03-01 00:00:00', '2027-02-01 00:00:00', 1, 4, 3, 1, 'Lot in', 'INV-9', 12.5, 0, '', 0)",
            $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]
        );
    }

    #[TestDox('UT-132 SECURITY: ids/qty arriving as strings are cast before reaching SQL (kills CastInt/CastFloat M-322,480,484,485,489,515,565,566,570,607,609)')]
    public function testStringInputsAreCastInSql(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 10, 0, 1, [1 => 10]);
        $this->db->on('/^SELECT rowid, reel FROM llx_product_stock WHERE fk_entrepot = 1 AND fk_product = 1$/', [['rowid' => 901, 'reel' => 10]]);
        $this->user->id = '1 OR 1=1';
        $m = $this->newMovement();
        $m->setOrigin('order_supplier', '8 OR 1=1');

        $r = $m->_create($this->user, '1 OR 1=1', '1 OR 1=1', '4.50', '3 OR 1=1', 0, 'x', '', '', '', '', 'L1');

        $this->assertGreaterThan(0, $r);
        $unsafe = $this->db->queriesMatching('/OR 1=1|4\.50/');
        $this->assertSame([], $unsafe, 'no raw input may reach a SQL statement');
        $this->assertStringContainsString(', 1, 4.5, 3, 1,', $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
        $this->assertContains('UPDATE llx_product_stock SET reel = 14.5 WHERE fk_entrepot = 1 AND fk_product = 1', $this->db->log);
    }

    #[TestDox('UT-133 SECURITY: new stock line INSERT casts qty/ids (kills M-570 casts)')]
    public function testStringInputsCastOnNewLine(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->_create($this->user, '1 OR 1=1', '1 OR 1=1', '2.50', 3);
        $this->assertContains('INSERT INTO llx_product_stock (reel, fk_entrepot, fk_product) VALUES (2.5, 1, 1)', $this->db->log);
    }

    // =============================================================== messages / rollback / commit

    #[TestDox('UT-134 BR-1 rejection message is exactly "<translated text> : <product ref>" (kills M-450..452 Concat/load)')]
    public function testExactRejectionMessage(): void
    {
        $this->givenProduct(1, 0, 3, 0, 0, [1 => 3]);
        $m = $this->newMovement();
        $this->assertSame(-8, $m->livraison($this->user, 1, 1, 4));
        $this->assertSame(self::NOT_ENOUGH . ' : SQE-P1', $m->error);
        $this->assertSame([self::NOT_ENOUGH . ' : SQE-P1'], $m->errors);
    }

    #[TestDox('UT-135 lot-level rejection names the product, lot, qty and warehouse ref (kills M-438/441/445)')]
    public function testLotRejectionMessage(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 2, 0, 1, [1 => 2]);
        $this->givenBatchDetail(901, ['L1' => 2]);
        $this->db->on("/^SELECT pb.rowid, pb.batch, pb.eatby, pb.sellby FROM llx_product_lot as pb WHERE pb.fk_product = 1 AND pb.batch = 'L1'$/", [['rowid' => 77, 'batch' => 'L1', 'eatby' => null, 'sellby' => null]]);
        $this->db->on('/FROM llx_entrepot WHERE rowid = 1$/', [[
            'rowid' => 1, 'entity' => 1, 'fk_parent' => null, 'fk_project' => null, 'label' => 'WH-MAIN', 'description' => '',
            'statut' => 1, 'lieu' => '', 'address' => '', 'zip' => '', 'town' => '', 'country_id' => null, 'phone' => '',
            'fax' => '', 'model_pdf' => '', 'import_key' => null, 'barcode' => null, 'fk_barcode_type' => null,
        ]]);
        $m = $this->newMovement();
        $this->assertSame(-8, $m->livraison($this->user, 1, 1, 3, 0, '', '', '', '', 'L1'));
        $this->assertStringContainsString("Qty for product 'SQE-P1' with lot 'L1' is 2 in warehouse 'WH-MAIN'", $m->error);
        $this->assertSame(1, $this->db->rollbacks);
    }

    #[TestDox('UT-136 every early lot failure rolls back exactly once (kills M-357/385/407/413 rollback removal)')]
    public function testLotFailuresRollBack(): void
    {
        $this->enableModule('productbatch');
        $lotSql = "/^SELECT pb.rowid, pb.batch, pb.eatby, pb.sellby FROM llx_product_lot as pb WHERE pb.fk_product = 1 AND pb.batch = 'L1'$/";
        $lotRow = ['rowid' => 77, 'entity' => 1, 'fk_product' => 1, 'batch' => 'L1', 'eatby' => null, 'sellby' => null,
            'eol_date' => null, 'manufacturing_date' => null, 'scrapping_date' => null, 'qc_frequency' => null, 'lifetime' => null,
            'model_pdf' => null, 'last_main_doc' => null, 'datec' => '2026-01-01 00:00:00', 'tms' => '2026-01-01 00:00:00',
            'fk_user_creat' => 1, 'fk_user_modif' => null, 'import_key' => null, 'note_public' => '', 'note_private' => ''];
        $d = dol_mktime(0, 0, 0, 1, 15, 2027);

        // expected rollbacks = inner transaction of Productlot (update/create) + outer one of _create()
        $cases = [
            'lot query fails'       => [fn () => $this->db->on($lotSql, false), ['', ''], -1, 1],
            'eatby update fails'    => [fn () => $this->db->on($lotSql, [$lotRow])->on('/FROM llx_product_lot as t WHERE t.rowid = 77$/', [$lotRow])->on('/^UPDATE llx_product_lot/', false), [$d, ''], -5, 2],
            'sellby update fails'   => [fn () => $this->db->on($lotSql, [$lotRow])->on('/FROM llx_product_lot as t WHERE t.rowid = 77$/', [$lotRow])->on('/^UPDATE llx_product_lot/', false), ['', $d], -5, 2],
            'new lot insert fails'  => [fn () => $this->db->on('/^INSERT INTO llx_product_lot/', false), ['', ''], -4, 2],
        ];
        foreach ($cases as $name => [$arrange, [$eat, $sell], $code, $rollbacks]) {
            $this->setUp();
            $this->enableModule('productbatch');
            $this->givenProduct(1, 0, 0, 0, 1, []);
            $arrange();
            ob_start();
            $r = $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', $eat, $sell, 'L1');
            ob_end_clean();
            $this->assertSame($code, $r, $name);
            $this->assertSame($rollbacks, $this->db->rollbacks, "$name: rollbacks");
            $this->assertSame(0, $this->db->transaction_opened, "$name: no transaction left open");
        }
    }

    #[TestDox('UT-137 new lot whose INSERT returns id 0 is treated as a failure (kills M-404 <= to <)')]
    public function testNewLotIdZeroIsFailure(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->db->insertIdFor['llx_product_lot'] = 0;
        $this->assertSame(-4, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1'));
    }

    #[TestDox('UT-138 correct_stock commits both transactions and saves extra fields (kills M-5733/5735)')]
    public function testCorrectStockCommits(): void
    {
        $this->givenProduct(1, 0, 20, 0, 0, [1 => 20]);
        $this->givenStockLine(1, 1, 20);
        $p = new \Product($this->db);
        $p->fetch(1);
        $extra = new class () {
            public function getOptionalsFromPost($t)
            {
                return ['options_reason' => 'audit'];
            }
        };
        $this->assertSame(1, $p->correct_stock($this->user, 1, 5, 0, 'x', 0, '', '', null, 0, $extra));
        // correct_stock() + _create() + insertExtraFields() each commit their own transaction
        $this->assertSame(3, $this->db->commits);
        $this->assertSame(0, $this->db->transaction_opened);
        $this->assertNotEmpty($this->db->queriesMatching('/stock_mouvement_extrafields/'), 'insertExtraFields() must run');
    }

    // =============================================================== hooks

    #[TestDox('UT-139 hook is initialised with context "mouvementstock" and receives all parameters (kills M-204/207)')]
    public function testHookContextAndParameters(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->reception($this->user, 1, 1, 2);
        $this->assertSame([['mouvementstock']], $this->hooks->initCalls);
        $this->assertSame('stockMovementCreate', $this->hooks->execCalls[0][0]);
        $this->assertSame('mouvementstock', $this->hooks->execCalls[0][2]);
        $this->assertSame(
            ['currentcontext', 'user', 'fk_product', 'entrepot_id', 'qty', 'type', 'price', 'label', 'inventorycode', 'datem', 'eatby', 'sellby', 'batch', 'skip_batch', 'id_product_batch'],
            $this->hooks->execCalls[0][1]
        );
    }

    // =============================================================== configuration flags left UNSET (fresh installation)

    #[TestDox('UT-140 BR-2 fresh install: STOCK_ALLOW_NEGATIVE_TRANSFER not set => negative stock forbidden (kills custom M-420 SQE_StockConfigDefaultFlip)')]
    public function testNegativeFlagUnsetMeansForbidden(): void
    {
        $this->unsetConst('STOCK_ALLOW_NEGATIVE_TRANSFER');
        $this->givenProduct(1, 0, 3, 0, 0, [1 => 3]);
        $this->assertSame(-8, $this->newMovement()->livraison($this->user, 1, 1, 4));
    }

    #[TestDox('UT-141 FR-03 fresh install: zero-price supplier receipt keeps AWP when the AWP option is not set (kills custom M-540, M-540 LogicalAnd)')]
    public function testAwpOptionUnsetKeepsPmp(): void
    {
        $this->givenProduct(1, 0, 10, 8, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
        $m = $this->newMovement();
        $m->setOrigin('order_supplier', 1);
        $m->reception($this->user, 1, 1, 10, 0);
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = 8,/'));
    }

    #[TestDox('UT-142 kits: PRODUIT_SOUSPRODUITS not set => no component movement (kills custom M-629 flip)')]
    public function testKitFlagUnset(): void
    {
        $this->unsetConst('PRODUIT_SOUSPRODUITS');
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->reception($this->user, 1, 1, 2);
        $this->assertCount(0, $this->db->queriesMatching('/product_association/'));
    }

    // =============================================================== kits (component movements)

    private function givenKit(): void
    {
        $this->setConst('PRODUIT_SOUSPRODUITS', 1);
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenProduct(2, 0, 100, 0, 0, [1 => 100]);
        $this->givenStockLine(1, 1, null);
        $this->givenStockLine(1, 2, 100, 902);
        $this->db->on('/FROM llx_product_association WHERE fk_product_pere = 1 AND incdec = 1/', [['fk_product_pere' => 1, 'fk_product_fils' => 2, 'qty' => 3]]);
    }

    #[TestDox('UT-143 kits: receiving 2 kits moves 6 components at price 0 (kills M-630, M-834/861 sub-product flag mutants)')]
    public function testKitReceiptMovesComponents(): void
    {
        $this->givenKit();
        $this->newMovement()->reception($this->user, 1, 1, 2, 15, 'kit in');
        $component = $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement.*VALUES \([^,]+, 2,/');
        $this->assertCount(1, $component);
        $this->assertStringContainsString(", 1, 6, 3, 1, 'kit in', null, 0, 0, '', 0)", $component[0]);
    }

    #[TestDox('UT-144 kits: dispatch via livraison also moves components (-6)')]
    public function testKitDispatchMovesComponents(): void
    {
        $this->givenKit();
        $this->givenProduct(1, 0, 5, 0, 0, [1 => 5]);
        $this->givenStockLine(1, 1, 5);
        $this->newMovement()->livraison($this->user, 1, 1, 2);
        $this->assertCount(1, $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement.*VALUES \([^,]+, 2, null, null, null, 1, -6, 2,/'));
    }

    #[TestDox('UT-145 kits: correct_stock also moves components (kills M-5727/5707 sub-product default mutants)')]
    public function testKitCorrectStockMovesComponents(): void
    {
        $this->givenKit();
        $p = new \Product($this->db);
        $p->fetch(1);
        $p->correct_stock($this->user, 1, 2, 0);
        $this->assertCount(1, $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement.*VALUES \([^,]+, 2,/'));
    }

    #[TestDox('UT-146 kits: no component movement when the parent movement already failed (kills M-629 LogicalAnd)')]
    public function testNoComponentAfterError(): void
    {
        $this->givenKit();
        $this->db->on('/^UPDATE llx_product as p SET pmp/', false);
        $this->assertSame(-6, $this->newMovement()->reception($this->user, 1, 1, 2));
        $this->assertCount(0, $this->db->queriesMatching('/product_association/'));
    }

    // =============================================================== AWP edge cases

    #[TestDox('UT-147 FR-03: existing stock but AWP never set (0) => AWP = entry price (kills M-543 > to >=)')]
    public function testExistingStockWithoutAwp(): void
    {
        $this->givenProduct(1, 0, 10, 0, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
        $this->newMovement()->reception($this->user, 1, 1, 10, 8);
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = 8,/'));
    }

    // =============================================================== qty = 0 at the domain layer

    #[TestDox('UT-148 _create() itself accepts qty 0 on an empty line (only the API rejects 0) (kills M-420 < to <=)')]
    public function testZeroQtyAtDomainLayer(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, [1 => 0]);
        $this->givenStockLine(1, 1, 0);
        $this->assertGreaterThan(0, $this->newMovement()->_create($this->user, 1, 1, 0, 2));
    }

    // =============================================================== lot dates with hours

    #[TestDox('UT-149 lot eat-by with a time of day equal to the stored DATE is accepted (kills M-336 dol_mktime +-1, M-337 LogicalAnd)')]
    public function testEatbyWithHoursMatchesDate(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->givenStockLine(1, 1, null);
        $this->db->on("/FROM llx_product_lot as pb WHERE pb.fk_product = 1 AND pb.batch = 'L1'$/", [['rowid' => 77, 'batch' => 'L1', 'eatby' => '2027-01-15 00:00:00', 'sellby' => '2027-01-10 00:00:00']]);
        $eatWithHours = dol_mktime(14, 30, 0, 1, 15, 2027);
        $sellWithHours = dol_mktime(9, 5, 0, 1, 10, 2027);
        $this->assertGreaterThan(0, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', $eatWithHours, $sellWithHours, 'L1'));
    }

    // =============================================================== lot flags without the module

    #[TestDox('UT-150 lot product while module productbatch is DISABLED: no lot rules, no lot writes (kills M-305/421/584/641 LogicalAnd)')]
    public function testLotProductWithModuleDisabled(): void
    {
        $this->givenProduct(1, 0, 0, 0, 2, []); // serial product, module OFF
        $this->givenStockLine(1, 1, null);
        $this->assertGreaterThan(0, $this->newMovement()->_create($this->user, 1, 1, 5, 3));
        $this->assertCount(0, $this->db->queriesMatching('/product_lot|product_batch as t|INSERT INTO llx_product_batch|sum\(pb.qty\)/'));
    }

    #[TestDox('UT-151 lot product dispatch with module disabled uses the plain (non-lot) stock rule (kills M-421)')]
    public function testLotProductDispatchModuleDisabled(): void
    {
        $this->givenProduct(1, 0, 3, 0, 1, [1 => 3]);
        $this->assertSame(-8, $this->newMovement()->livraison($this->user, 1, 1, 4));
    }

    #[TestDox('UT-152 no product_batch write after an earlier failure (kills M-584 LogicalAnd)')]
    public function testNoBatchWriteAfterError(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->givenStockLine(1, 1, null);
        $this->db->on('/^INSERT INTO llx_product_stock/', false);
        $this->assertSame(-6, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1'));
        $this->assertCount(0, $this->db->queriesMatching(self::BATCH_WRITE));
    }

    #[TestDox('UT-153 product without lots and no force flag: product_batch untouched (kills M-584 sub-expression mutants)')]
    public function testNoBatchWriteForPlainProduct(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->_create($this->user, 1, 1, 5, 3, 0, '', '', '', '', '', '', false, 0, 0, 0, false);
        $this->assertCount(0, $this->db->queriesMatching(self::BATCH_WRITE));
    }

    #[TestDox('UT-154 lot product with skip_batch=true: product_batch untouched (kills M-584 || mutant)')]
    public function testSkipBatchNoBatchWrite(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->_create($this->user, 1, 1, 5, 3, 0, '', '', '', '', '', 'L1', true);
        $this->assertCount(0, $this->db->queriesMatching(self::BATCH_WRITE));
    }

    #[TestDox('UT-155 product_batch id 0 means "unknown": no lookup by rowid 0 (kills M-585 > to >=)')]
    public function testBatchIdZeroNotFetched(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->givenStockLine(1, 1, 3);
        $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1', '', 0);
        $this->assertCount(0, $this->db->queriesMatching('/WHERE t.rowid = 0$/'));
    }

    #[TestDox('UT-156 product_batch create returning id 0 is NOT an error (kills M-595 < to <=)')]
    public function testBatchCreateIdZeroIsNotError(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->givenStockLine(1, 1, 3);
        $this->db->insertIdFor['llx_product_batch'] = 0;
        $this->assertGreaterThan(0, $this->newMovement()->reception($this->user, 1, 1, 5, 0, 'x', '', '', 'L1'));
    }

    #[TestDox('UT-157 serial uniqueness is not checked after a failed trigger nor for qty 0 (kills M-641/642)')]
    public function testSerialCheckSkipped(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 2, []);
        $this->givenStockLine(1, 1, null);
        $m = $this->newMovement();
        $m->triggerResult = -1;
        $this->assertSame(-6, $m->reception($this->user, 1, 1, 1, 0, 'x', '', '', 'S1'));
        $this->assertCount(0, $this->db->queriesMatching('/sum\(pb.qty\)/'));

        $this->setUp();
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 2, []);
        $this->givenStockLine(1, 1, null);
        $this->newMovement()->_create($this->user, 1, 1, 0, 3, 0, '', '', '', '', '', 'S1');
        $this->assertCount(0, $this->db->queriesMatching('/sum\(pb.qty\)/'));
    }

    #[TestDox('UT-158 services (stock not managed) never fire the STOCK_MOVEMENT trigger (kills M-633 LogicalAnd)')]
    public function testServiceDoesNotFireTrigger(): void
    {
        $this->givenProduct(1, 1, 0, 0, 0, []);
        $m = $this->newMovement();
        $m->triggerResult = -1; // would make the movement fail if it were called
        $this->assertGreaterThanOrEqual(0, $m->reception($this->user, 1, 1, 3));
    }

    // =============================================================== correct_stock input parsing

    #[TestDox('UT-159 correct_stock: 0 pieces with movement "add" stays an ADD (type 0) (kills M-5715 < to <=)')]
    public function testCorrectStockZeroPieces(): void
    {
        $this->givenProduct(1, 0, 20, 0, 0, [1 => 20]);
        $this->givenStockLine(1, 1, 20);
        $p = new \Product($this->db);
        $p->fetch(1);
        $p->correct_stock($this->user, 1, 0, 0);
        $this->assertMatchesRegularExpression('/, 1, 0, 0, 1, /', $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    #[TestDox('UT-160 correct_stock: quantity typed with spaces " 5 " is trimmed (kills M-5722/5723 UnwrapTrim)')]
    public function testCorrectStockTrimsQuantity(): void
    {
        foreach ([0 => 25, 1 => 15] as $movement => $reel) {
            $this->setUp();
            $this->givenProduct(1, 0, 20, 0, 0, [1 => 20]);
            $this->givenStockLine(1, 1, 20);
            $p = new \Product($this->db);
            $p->fetch(1);
            $p->correct_stock($this->user, 1, ' 5 ', $movement);
            $this->assertContains("UPDATE llx_product_stock SET reel = $reel WHERE fk_entrepot = 1 AND fk_product = 1", $this->db->log);
        }
    }

    #[TestDox('UT-161 correct_stock enforces lot data for lot products (kills M-5727 FalseValue on skip_batch)')]
    public function testCorrectStockLotProductNeedsLot(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 20, 0, 1, [1 => 20]);
        $p = new \Product($this->db);
        $p->fetch(1);
        $this->assertSame(-1, $p->correct_stock($this->user, 1, 5, 0));
    }

    // =============================================================== API

    private function api(): \StockMovements
    {
        $this->grantRights(['stock' => ['lire', 'creer']]);
        \DolibarrApiAccess::$user = $this->user;
        return new \StockMovements();
    }

    #[TestDox('UT-162 FR-05 API: unknown product id -> 503 and nothing written (kills M-200 <= to <)')]
    public function testApiUnknownProduct(): void
    {
        try {
            $this->api()->post(999, 1, 5);
            $this->fail('expected RestException');
        } catch (RestException $e) {
            $this->assertSame(503, $e->getCode());
            $this->assertSame('Error when create stock movement : ', $e->getMessage(), 'kills M-205 Concat');
        }
    }

    #[TestDox('UT-163 API default type is 2 (output) and default origin id 0 (kills M-176 default mutants)')]
    public function testApiDefaults(): void
    {
        $this->givenProduct(1, 0, 10, 0, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
        $this->api()->post(1, 1, -3);
        $this->assertStringEndsWith(", 1, -3, 2, 1, '', null, 0, 0, '', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    /**
     * DEF-03: the API docblock says $dlc = EAT-BY and $dluo = SELL-BY, but post() maps
     * $dluo -> eatBy and $dlc -> sellBy. This test pins the ACTUAL (swapped) behaviour so a fix is visible.
     */
    #[TestDox('UT-164 DEF-03: API dlc/dluo are stored swapped (dlc -> sellby, dluo -> eatby) (kills M-195/196 Ternary)')]
    public function testApiDatesSwapped(): void
    {
        $this->givenProduct(1, 0, 10, 0, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
        $this->api()->post(1, 1, 5, 3, 'L1', '', '', '', '', '2027-03-01', '2027-02-01');
        $insert = $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0];
        // columns: batch, eatby, sellby
        $this->assertStringContainsString("'L1', '2027-02-01 00:00:00', '2027-03-01 00:00:00'", $insert);
    }

    // =============================================================== round 2 (after 2nd Infection run)

    #[TestDox('UT-165 default arguments of _create(): price 0, cleans empty lines, moves kit components, lot rules ON, no forced batch update (kills M-191 defaults)')]
    public function testCreateDefaultArguments(): void
    {
        $this->setConst('PRODUIT_SOUSPRODUITS', 1);
        $this->givenProduct(1, 0, 0, 0, 0, []);
        $this->givenStockLine(1, 1, null);
        $this->enableModule('productbatch');

        $this->newMovement()->_create($this->user, 1, 1, 7, 3);

        $this->assertStringEndsWith(", 1, 7, 3, 1, '', null, 0, 0, '', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0], 'price defaults to 0');
        $this->assertCount(1, $this->db->queriesMatching('/^DELETE FROM llx_product_stock WHERE reel = 0/'), 'donotcleanemptylines defaults to 0');
        $this->assertCount(1, $this->db->queriesMatching('/product_association/'), 'disablestockchangeforsubproduct defaults to 0');
        $this->assertCount(0, $this->db->queriesMatching(self::BATCH_WRITE), 'force_update_batch defaults to false');

        // skip_batch defaults to false => a lot product without lot is refused
        $this->setUp();
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->assertSame(-2, $this->newMovement()->_create($this->user, 1, 1, 7, 3));

        // id_product_batch defaults to 0 => the product_batch record is searched by lot number, never by rowid
        $this->setUp();
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->givenStockLine(1, 1, null);
        $this->assertGreaterThan(0, $this->newMovement()->_create($this->user, 1, 1, 7, 3, 0, '', '', '', '', '', 'L1'));
        $this->assertCount(0, $this->db->queriesMatching('/FROM llx_product_batch as t .*WHERE t.rowid = /'));
    }

    #[TestDox('UT-166 default arguments of reception()/livraison(): price 0, lines cleaned, no product_batch lookup by id (kills M-828/855 defaults)')]
    public function testWrapperDefaultArguments(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 10, 4, 1, [1 => 10]);
        $this->givenBatchDetail(901, ['L1' => 10]);
        $this->givenStockLine(1, 1, 10);

        $this->newMovement()->reception($this->user, 1, 1, 2, 0, '', '', '', 'L1');
        $this->assertStringEndsWith(", 1, 2, 3, 1, '', null, 0, 0, '', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
        $this->assertCount(1, $this->db->queriesMatching('/^DELETE FROM llx_product_stock WHERE reel = 0/'));
        $this->assertCount(0, $this->db->queriesMatching('/WHERE t.rowid = -?1$/'));

        $this->db->log = [];
        $this->newMovement()->livraison($this->user, 1, 1, 2, 0, '', '', '', '', 'L1');
        $this->assertStringEndsWith(", 1, -2, 2, 1, '', null, 0, 0, '', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
        $this->assertCount(1, $this->db->queriesMatching('/^DELETE FROM llx_product_stock WHERE reel = 0/'));
        $this->assertCount(0, $this->db->queriesMatching('/WHERE t.rowid = -?1$/'));

        // price default: call with the fewest arguments (plain product, no lot)
        $this->setUp();
        $this->givenProduct(1, 0, 10, 4, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
        $this->newMovement()->livraison($this->user, 1, 1, 2);
        $this->assertStringEndsWith(", 1, -2, 2, 1, '', null, 0, 0, '', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0], 'livraison() price defaults to 0');
        $this->db->log = [];
        $this->newMovement()->reception($this->user, 1, 1, 2);
        $this->assertStringEndsWith(", 1, 2, 3, 1, '', null, 0, 0, '', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0], 'reception() price defaults to 0');
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = 4,/'), 'reception() price 0 keeps AWP');
    }

    #[TestDox('UT-167 default price of correct_stock() is 0 (kills M-5707 defaults)')]
    public function testCorrectStockDefaultPrice(): void
    {
        $this->givenProduct(1, 0, 10, 4, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
        $p = new \Product($this->db);
        $p->fetch(1);
        $p->correct_stock($this->user, 1, 5, 0);
        $this->assertStringEndsWith(", 1, 5, 0, 1, '', null, 0, 0, '', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    #[TestDox('UT-168 lot-required error is translated (the code loads the "errors" domain itself) (kills M-307)')]
    public function testLotRequiredMessageTranslated(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $m = $this->newMovement();
        $m->reception($this->user, 1, 1, 5);
        $this->assertSame(["Error, trying to make a stock movement without lot/serial information, on product 'SQE-P1' requiring lot/serial information"], $m->errors);
    }

    #[TestDox('UT-169 conflicting lot date error is translated (the code loads the "stocks" domain itself) (kills M-339)')]
    public function testLotDateConflictMessageTranslated(): void
    {
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 0, 0, 1, []);
        $this->db->on("/FROM llx_product_lot as pb WHERE pb.fk_product = 1 AND pb.batch = 'L1'$/", [['rowid' => 77, 'batch' => 'L1', 'eatby' => '2027-01-15 00:00:00', 'sellby' => null]]);
        $m = $this->newMovement();
        $this->assertSame(-3, $m->reception($this->user, 1, 1, 5, 0, 'x', dol_mktime(0, 0, 0, 2, 1, 2027), '', 'L1'));
        $this->assertStringStartsWith('This lot/serial number (<strong>L1</strong>) already exists but with different eatby or sellby date', $m->errors[0]);
    }

    #[TestDox('UT-170 lot product with module disabled gets the PLAIN not-enough message, not the lot one (kills M-421)')]
    public function testPlainMessageWhenModuleDisabled(): void
    {
        // _create() called directly with skip_batch=false (livraison() would force skip_batch=true
        // because the module is off, which hides the difference)
        $this->givenProduct(1, 0, 3, 0, 1, [1 => 3]);
        $m = $this->newMovement();
        $this->assertSame(-8, $m->_create($this->user, 1, 1, -4, 2, 0, '', '', '', '', '', 'L1', false));
        $this->assertSame(self::NOT_ENOUGH . ' : SQE-P1', $m->error);
    }

    #[TestDox('UT-171 API error message = fixed prefix + business message (kills M-205 Concat)')]
    public function testApiErrorMessageOrder(): void
    {
        $this->givenProduct(1, 0, 3, 0, 0, [1 => 3]);
        try {
            $this->api()->post(1, 1, -4);
            $this->fail('expected RestException');
        } catch (RestException $e) {
            $this->assertSame('Error when create stock movement : ' . self::NOT_ENOUGH . ' : SQE-P1', $e->getMessage());
        }
    }
}

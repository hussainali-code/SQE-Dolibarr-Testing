<?php
/**
 * Browser path of WF1/WF2: the "Correct stock" form (product/stock/product.php?action=correct_stock)
 * calls Product::correct_stock($user, $warehouse, $nbpiece, $movement 0=add/1=remove, ...).
 *
 * Requirements: FR-01, FR-06, FR-07   Business rules: BR-1, BR-3
 * Techniques: EP on $movement and sign of $nbpiece, decision table, statement/branch coverage
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use SQE\Tests\Unit\Support\DolibarrTestCase;

#[CoversMethod(\Product::class, 'correct_stock')]
final class CorrectStockTest extends DolibarrTestCase
{
    private function product(float $stock = 20): \Product
    {
        $this->givenProduct(1, 0, $stock, 0, 0, [1 => $stock]);
        $this->givenStockLine(1, 1, $stock);
        $p = new \Product($this->db);
        $p->fetch(1);
        $this->db->log = [];
        return $p;
    }

    /**
     *  nbpiece | movement | effective movement | stored value
     *   +5     |   0      | add                | +5
     *   +5     |   1      | remove             | -5
     *   -5     |   0      | remove (forced 1)  | -5
     *   -5     |   1      | remove             | -5
     */
    public static function movements(): array
    {
        return [
            'UT-100 +5 add'               => [5, 0, 25, 0],
            'UT-101 +5 remove'            => [5, 1, 15, 1],
            'UT-102 -5 with add => remove' => [-5, 0, 15, 1],
            'UT-103 -5 remove'            => [-5, 1, 15, 1],
        ];
    }

    #[DataProvider('movements')]
    #[TestDox('Correct-stock decision table: $_dataName -> reel $expectedReel')]
    public function testCorrectStockDirection(float $nb, int $movement, float $expectedReel, int $expectedType): void
    {
        $p = $this->product();
        $this->assertSame(1, $p->correct_stock($this->user, 1, $nb, $movement, 'Form correction'));
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product_stock SET reel = ' . $expectedReel . ' WHERE/'));
        $this->assertMatchesRegularExpression('/, 1, -?5, ' . $expectedType . ', 1, \'Form correction\'/', $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    #[TestDox('UT-104 BR-1 via form: removing 21 from 20 is refused, error message copied to the product, rollback')]
    public function testFormOverDispatchRejected(): void
    {
        $p = $this->product(20);
        $this->assertSame(-1, $p->correct_stock($this->user, 1, 21, 1, 'too much'));
        $this->assertStringContainsString('SQE-P1', $p->error);
        $this->assertNotEmpty($p->errors);
        $this->assertCount(0, $this->db->queriesMatching('/^(INSERT|UPDATE)/'));
        $this->assertSame(2, $this->db->rollbacks, 'inner (_create) and outer (correct_stock) transactions are both rolled back');
    }

    #[TestDox('UT-105 FR-05 EP: no warehouse selected (0) -> -1, nothing done')]
    public function testNoWarehouse(): void
    {
        $p = $this->product();
        $this->assertSame(-1, $p->correct_stock($this->user, 0, 5, 0));
        $this->assertSame([], $this->db->log);
    }

    /**
     * Observation DEF-02: a negative warehouse id passes the "if ($id_entrepot)" guard, _create() returns 0
     * (= nothing done) but correct_stock() treats 0 as success and returns 1.
     */
    #[TestDox('UT-106 DEF-02: negative warehouse id -> _create() does nothing but correct_stock() reports success (1)')]
    public function testNegativeWarehouseReportedAsSuccess(): void
    {
        $p = $this->product();
        $this->assertSame(1, $p->correct_stock($this->user, -1, 5, 0));
        $this->assertCount(0, $this->db->queriesMatching('/^(INSERT|UPDATE)/'));
    }

    #[TestDox('UT-107 extra fields posted with the form are saved on the movement')]
    public function testExtraFieldsSaved(): void
    {
        $p = $this->product();
        $extrafields = new class () {
            public int $calls = 0;
            public function getOptionalsFromPost($elementtype)
            {
                $this->calls++;
                return [];
            }
        };
        $this->assertSame(1, $p->correct_stock($this->user, 1, 5, 0, 'with extrafields', 0, '', '', null, 0, $extrafields));
        $this->assertSame(1, $extrafields->calls);
    }

    #[TestDox('UT-108 origin given in the form is stored on the movement')]
    public function testOriginPassedThrough(): void
    {
        $p = $this->product();
        $p->correct_stock($this->user, 1, 5, 0, 'from PO', 0, '', 'order_supplier', 12);
        $this->assertStringEndsWith(", 12, 'order_supplier', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }
}

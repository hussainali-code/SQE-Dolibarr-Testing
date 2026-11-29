<?php
/**
 * WF2 — Dispatch Stock : unit tests of the REAL Dolibarr code
 *   MouvementStock::livraison()  ->  MouvementStock::_create()  (type 2 = stock decrease)
 *
 * Requirements: FR-06, FR-07, FR-08, FR-09, FR-11
 * Business rules:
 *   BR-1 (boundary)  a decrease of q is accepted only if q <= real stock of the product in that warehouse
 *   BR-2 (decision)  the sufficiency check runs iff  A && B && C
 *                       A = stock is managed for the product   (type != service  ||  STOCK_SUPPORTS_SERVICES)
 *                       B = movement is a decrease              (qty < 0)
 *                       C = negative stock is NOT allowed       (!STOCK_ALLOW_NEGATIVE_TRANSFER)
 *                    and the movement is rejected iff the check runs AND
 *                       D = (line exists) && (real is empty || real < |qty|)
 *   BR-3 (state)     stock line state: NONE -> POSITIVE -> NONE ; POSITIVE -> NEGATIVE is forbidden
 *
 * Techniques: BVA (3-point), decision table, MCC + MC/DC, state transition
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use SQE\Tests\Unit\Support\DolibarrTestCase;

#[CoversMethod(\MouvementStock::class, 'livraison')]
#[CoversMethod(\MouvementStock::class, '_create')]
final class DispatchStockTest extends DolibarrTestCase
{
    private const STOCK = 30;

    // ------------------------------------------------------------------ BR-1 boundary (3-point BVA)

    public static function br1Boundary(): array
    {
        // stock on hand = 30 ; boundary is qty == 30
        return [
            'UT-20 just below (29) accepted' => [29, true,  1],
            'UT-21 exactly at (30) accepted' => [30, true,  0],
            'UT-22 just above (31) rejected' => [31, false, null],
        ];
    }

    #[DataProvider('br1Boundary')]
    #[TestDox('BR-1 BVA: dispatch $qty from stock 30 -> accepted=$accepted')]
    public function testBr1DispatchBoundary(int $qty, bool $accepted, ?int $expectedReel): void
    {
        $this->givenProduct(1, 0, self::STOCK, 0, 0, [1 => self::STOCK]);
        $this->givenStockLine(1, 1, self::STOCK);
        $m = $this->newMovement();

        $result = $m->livraison($this->user, 1, 1, $qty, 0, 'Dispatch BVA');

        if ($accepted) {
            $this->assertGreaterThan(0, $result);
            $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product_stock SET reel = ' . $expectedReel . ' WHERE/'));
            $this->assertSame(1, $this->db->commits);
        } else {
            $this->assertSame(-8, $result, 'over-dispatch must be rejected with code -8');
            $this->assertStringContainsString('SQE-P1', $m->error);
            $this->assertNotEmpty($m->errors);
            $this->assertCount(0, $this->db->queriesMatching('/^(INSERT|UPDATE|DELETE)/'), 'nothing may be written when rejected');
            $this->assertSame(1, $this->db->rollbacks);
        }
    }

    #[TestDox('UT-23 FR-06: dispatch is journaled with NEGATIVE value and type 2')]
    public function testDispatchJournaledAsNegativeType2(): void
    {
        $this->givenProduct(1, 0, self::STOCK, 0, 0, [1 => self::STOCK]);
        $this->givenStockLine(1, 1, self::STOCK);
        $this->newMovement()->livraison($this->user, 1, 1, 4, 0, 'SO-1001');
        $this->assertMatchesRegularExpression("/, 1, -4, 2, 1, 'SO-1001',/", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    #[TestDox('UT-24 FR-06: a decrease never changes the AWP (keeps old pmp)')]
    public function testDecreaseKeepsAwp(): void
    {
        $this->givenProduct(1, 0, self::STOCK, 7.5, 0, [1 => self::STOCK]);
        $this->givenStockLine(1, 1, self::STOCK);
        $this->newMovement()->livraison($this->user, 1, 1, 4, 99, 'price ignored');
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product as p SET pmp = 7.5,/'));
    }

    #[TestDox('UT-25 BR-2 D: line exists with EMPTY real stock (0) -> any decrease rejected')]
    public function testLineWithZeroRealRejects(): void
    {
        $this->givenProduct(1, 0, 0, 0, 0, [1 => 0]);
        $this->assertSame(-8, $this->newMovement()->livraison($this->user, 1, 1, 1, 0, 'x'));
    }

    // ------------------------------------------------------------------ BR-2 MCC (all 8 combinations of A,B,C)

    /**
     * MCC table for the guard  A && B && C   (stock on hand 30, |qty| = 31 so D is TRUE whenever evaluated)
     *  #  A  B  C  | guard | outcome
     *  1  T  T  T  |  T    | REJECT (-8)
     *  2  T  T  F  |  F    | accept (negative allowed)
     *  3  T  F  T  |  F    | accept (increase)
     *  4  T  F  F  |  F    | accept
     *  5  F  T  T  |  F    | accept (service, stock not managed)
     *  6  F  T  F  |  F    | accept
     *  7  F  F  T  |  F    | accept
     *  8  F  F  F  |  F    | accept
     * MC/DC independence pairs (from rows of this table):
     *   A : (1,5)   B : (1,3)   C : (1,2)
     */
    public static function br2Mcc(): array
    {
        return [
            'MCC-1 A=T B=T C=T' => [true,  true,  true,  false],
            'MCC-2 A=T B=T C=F' => [true,  true,  false, true],
            'MCC-3 A=T B=F C=T' => [true,  false, true,  true],
            'MCC-4 A=T B=F C=F' => [true,  false, false, true],
            'MCC-5 A=F B=T C=T' => [false, true,  true,  true],
            'MCC-6 A=F B=T C=F' => [false, true,  false, true],
            'MCC-7 A=F B=F C=T' => [false, false, true,  true],
            'MCC-8 A=F B=F C=F' => [false, false, false, true],
        ];
    }

    #[DataProvider('br2Mcc')]
    #[TestDox('BR-2 $_dataName -> accepted=$accepted')]
    public function testBr2MultipleConditionCoverage(bool $a, bool $b, bool $c, bool $accepted): void
    {
        // A: physical product (type 0) => stock managed ; service (type 1) => not managed
        $this->givenProduct(1, $a ? 0 : 1, self::STOCK, 0, 0, [1 => self::STOCK]);
        $this->givenStockLine(1, 1, self::STOCK);
        // C: negative stock NOT allowed
        $this->setConst('STOCK_ALLOW_NEGATIVE_TRANSFER', $c ? 0 : 1);
        // B: decrease (qty<0) vs increase
        $qty = $b ? -31 : 31;
        $type = $b ? 2 : 3;

        $result = $this->newMovement()->_create($this->user, 1, 1, $qty, $type, 0, 'MCC');

        if ($accepted) {
            $this->assertGreaterThanOrEqual(0, $result, 'movement must be accepted');
            $this->assertSame(0, $this->db->rollbacks);
        } else {
            $this->assertSame(-8, $result);
            $this->assertSame(1, $this->db->rollbacks);
        }
        // A=F => service: nothing is written into stock tables
        if (!$a) {
            $this->assertCount(0, $this->db->queriesMatching('/llx_product_stock|llx_stock_mouvement/'));
        }
    }

    #[TestDox('UT-26 BR-2 A via option: service WITH STOCK_SUPPORTS_SERVICES=1 is stock-managed and over-dispatch is rejected')]
    public function testServiceWithStockSupportIsChecked(): void
    {
        $this->setConst('STOCK_SUPPORTS_SERVICES', 1);
        $this->givenProduct(1, 1, self::STOCK, 0, 0, [1 => self::STOCK]);
        $this->assertSame(-8, $this->newMovement()->livraison($this->user, 1, 1, 31, 0, 'svc'));
    }

    // ------------------------------------------------------------------ BR-3 state transitions

    #[TestDox('UT-27 BR-3 POSITIVE->NONE: dispatching the whole stock sets reel=0 and the empty line is cleaned')]
    public function testDispatchAllRemovesLine(): void
    {
        $this->givenProduct(1, 0, 6, 0, 0, [1 => 6]);
        $this->givenStockLine(1, 1, 6);
        $this->assertGreaterThan(0, $this->newMovement()->livraison($this->user, 1, 1, 6, 0, 'all'));
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product_stock SET reel = 0 WHERE/'));
        $this->assertCount(1, $this->db->queriesMatching('/^DELETE FROM llx_product_stock WHERE reel = 0/'));
    }

    #[TestDox('UT-28 BR-3 POSITIVE->NEGATIVE allowed only when STOCK_ALLOW_NEGATIVE_TRANSFER=1 (reel becomes -1)')]
    public function testNegativeAllowedTransition(): void
    {
        $this->setConst('STOCK_ALLOW_NEGATIVE_TRANSFER', 1);
        $this->givenProduct(1, 0, 6, 0, 0, [1 => 6]);
        $this->givenStockLine(1, 1, 6);
        $this->assertGreaterThan(0, $this->newMovement()->livraison($this->user, 1, 1, 7, 0, 'neg'));
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product_stock SET reel = -1 WHERE/'));
    }

    /**
     * BR-3 disallowed transition NONE -> NEGATIVE (defect D-01, GitHub issue #1).
     * With negative stock disabled, dispatching from a warehouse where the product has NO stock line must be
     * rejected like any other over-dispatch (-8, rollback, nothing written).
     * Dolibarr 20.0.0 skipped the check because of isset($product->stock_warehouse[$id]) (mouvementstock.class.php:449);
     * fixed by patches/D-01-negative-stock-without-line.patch, applied to the baseline by scripts/get-dolibarr-src.sh.
     */
    #[TestDox('UT-29 BR-3 NONE->NEGATIVE: dispatch from a warehouse with no stock line is rejected (D-01 fixed)')]
    public function testDispatchFromWarehouseWithoutLineIsRejected(): void
    {
        $this->givenProduct(1, 0, 30, 0, 0, [2 => 30]);  // stock exists only in warehouse 2
        $this->givenStockLine(1, 1, null);                // no line in warehouse 1

        $result = $this->newMovement()->livraison($this->user, 1, 1, 5, 0, 'from empty warehouse');

        $this->assertSame(-8, $result, 'D-01: dispatch from a warehouse holding nothing must be rejected');
        $this->assertCount(0, $this->db->queriesMatching('/^INSERT INTO llx_product_stock /'));
        $this->assertCount(0, $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/'));
        $this->assertSame(1, $this->db->rollbacks);
    }
}

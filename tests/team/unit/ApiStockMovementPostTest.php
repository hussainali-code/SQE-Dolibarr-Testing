<?php
/**
 * Server-side validation of the REST endpoint POST /api/index.php/stockmovements
 *   StockMovements::post()  (htdocs/product/stock/class/api_stockmovements.class.php)
 *
 * Requirements: FR-04 (qty 0 rejected), FR-10 (permission)   Business rules: BR-4, BR-1 (via _create)
 * Techniques: EP, 3-point BVA on qty around 0, decision table (type x sign), statement/branch coverage
 * This function is also the one used for the hand-calculated cyclomatic complexity (see docs/static-analysis).
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit;

use Luracast\Restler\RestException;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use SQE\Tests\Unit\Support\DolibarrTestCase;

#[CoversMethod(\StockMovements::class, 'post')]
final class ApiStockMovementPostTest extends DolibarrTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->grantRights(['stock' => ['lire', 'creer'], 'produit' => ['lire']]);
        \DolibarrApiAccess::$user = $this->user;
        $this->givenProduct(1, 0, 10, 0, 0, [1 => 10]);
        $this->givenStockLine(1, 1, 10);
    }

    private function api(): \StockMovements
    {
        return new \StockMovements();
    }

    private function expectRest(int $code, callable $fn, string $messagePart = ''): RestException
    {
        try {
            $fn();
        } catch (RestException $e) {
            $this->assertSame($code, $e->getCode());
            if ($messagePart !== '') {
                $this->assertStringContainsString($messagePart, $e->getMessage());
            }
            return $e;
        }
        $this->fail("RestException $code expected");
    }

    #[TestDox('UT-110 BR-4: user WITHOUT stock->creer gets 403 and nothing is written')]
    public function testPermissionDenied(): void
    {
        $this->grantRights(['stock' => ['lire']]);
        \DolibarrApiAccess::$user = $this->user;
        $this->expectRest(403, fn () => $this->api()->post(1, 1, 5));
        $this->assertCount(0, $this->db->queriesMatching('/^(INSERT|UPDATE)/'));
    }

    public static function qtyAroundZero(): array
    {
        // 3-point BVA around the forbidden value 0
        return [
            'UT-111 qty -1 (just below 0) accepted as decrease' => [-1, 9],
            'UT-112 qty 0 (at) rejected'                        => [0, null],
            'UT-113 qty +1 (just above 0) accepted as increase' => [1, 11],
        ];
    }

    #[DataProvider('qtyAroundZero')]
    #[TestDox('FR-04 BVA: $_dataName')]
    public function testQtyBoundaryAroundZero(float $qty, ?int $expectedReel): void
    {
        if ($expectedReel === null) {
            // Endpoint weakness D-03: a client input error is reported as 503 Service Unavailable instead of 400
            $this->expectRest(503, fn () => $this->api()->post(1, 1, $qty), 'quantity of 0');
            $this->assertSame([], $this->db->log);
            return;
        }
        $id = $this->api()->post(1, 1, $qty);
        $this->assertGreaterThan(0, $id);
        $this->assertCount(1, $this->db->queriesMatching('/^UPDATE llx_product_stock SET reel = ' . $expectedReel . ' WHERE/'));
    }

    /**
     * Decision table: requested type x sign of qty -> stored type_mouvement
     *  type | qty>=0 | stored
     *   0   |  T     | 0
     *   1   |  T     | 0   (normalised: an "output" with positive qty is an input)
     *   1   |  F     | 1
     *   2   |  T     | 3   (normalised)
     *   2   |  F     | 2
     *   3   |  T     | 3
     */
    public static function typeNormalisation(): array
    {
        return [
            'UT-114 type 0, +4' => [0, 4, 0],
            'UT-115 type 1, +4' => [1, 4, 0],
            'UT-116 type 1, -4' => [1, -4, 1],
            'UT-117 type 2, +4' => [2, 4, 3],
            'UT-118 type 2, -4' => [2, -4, 2],
            'UT-119 type 3, +4' => [3, 4, 3],
        ];
    }

    #[DataProvider('typeNormalisation')]
    #[TestDox('Type normalisation: $_dataName -> stored type $stored')]
    public function testTypeNormalisation(int $type, float $qty, int $stored): void
    {
        $this->api()->post(1, 1, $qty, $type);
        $this->assertMatchesRegularExpression('/, 1, ' . preg_quote((string) $qty, '/') . ', ' . $stored . ', /', $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    #[TestDox('UT-120 BR-1 through API: over-dispatch returns 503 with the business error text, stock unchanged')]
    public function testOverDispatchViaApi(): void
    {
        $this->expectRest(503, fn () => $this->api()->post(1, 1, -11), 'Error when create stock movement');
        $this->assertCount(0, $this->db->queriesMatching('/^UPDATE llx_product_stock/'));
    }

    #[TestDox('UT-121 failure with only $errors[] (no ->error) still reports the messages')]
    public function testFailureMessageFromErrorsArray(): void
    {
        // lot-managed product without a lot: _create() returns -2 and fills ->errors[] only
        $this->enableModule('productbatch');
        $this->givenProduct(1, 0, 10, 0, 1, [1 => 10]);
        $e = $this->expectRest(503, fn () => $this->api()->post(1, 1, 5, 3), 'Error when create stock movement : ');
        $this->assertStringContainsString('SQE-P1', $e->getMessage());
    }

    #[TestDox('UT-122 dates (datem, dlc, dluo), code and label are converted and stored')]
    public function testDatesAndLabels(): void
    {
        $this->api()->post(1, 1, 5, 3, '', 'MV-42', 'API receipt', '', '2026-11-01 08:00:00', '2027-01-01', '2027-02-01');
        $insert = $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0];
        $this->assertStringContainsString("VALUES ('2026-11-01 08:00:00'", $insert);
        $this->assertStringContainsString("'API receipt', 'MV-42'", $insert);
    }

    #[TestDox('UT-123 origin_type/origin_id are forwarded to the movement')]
    public function testOriginForwarded(): void
    {
        $this->api()->post(1, 1, 5, 3, '', '', '', '', '', '', '', 'order_supplier', 8);
        $this->assertStringEndsWith(", 8, 'order_supplier', 0)", $this->db->queriesMatching('/^INSERT INTO llx_stock_mouvement/')[0]);
    }

    /**
     * D-02 (found by the API tests, AT-23): the endpoint checks right 1002 `stock->creer`
     * ("Create/Modify stocks" = warehouses) instead of 1005 `stock->mouvement->creer`
     * ("Create/modify stock movements"). A Warehouse Clerk holding exactly the movement rights is refused.
     * This pins the ACTUAL behaviour; flip the assertion when D-02 is fixed.
     */
    #[TestDox('UT-172 D-02: clerk with movement right 1005 but not 1002 is refused with 403 (wrong right checked)')]
    public function testClerkWithMovementRightIsRefused(): void
    {
        $this->user->admin = 0;
        $this->user->rights = (object) [
            'produit' => (object) ['lire' => 1],
            'stock' => (object) ['lire' => 1, 'mouvement' => (object) ['lire' => 1, 'creer' => 1]],
        ];
        \DolibarrApiAccess::$user = $this->user;
        $this->assertSame(1, $this->user->hasRight('stock', 'mouvement', 'creer'), 'precondition: clerk holds right 1005');
        $this->assertSame(0, $this->user->hasRight('stock', 'creer'), 'precondition: clerk does not hold right 1002');

        $this->expectRest(403, fn () => $this->api()->post(1, 1, 5));
        $this->assertCount(0, $this->db->queriesMatching('/^(INSERT|UPDATE)/'));
    }
}

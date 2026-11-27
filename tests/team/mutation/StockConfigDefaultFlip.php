<?php
/**
 * Custom mutator #2 — BR-2 (decision: check runs iff stock-managed && decrease && negative NOT allowed)
 *
 * Fault model: the stock configuration flags that drive BR-2 are read with the wrong DEFAULT value,
 * e.g. after a refactoring or a missing row in llx_const:
 *      getDolGlobalInt('STOCK_ALLOW_NEGATIVE_TRANSFER')   ==>  getDolGlobalInt('STOCK_ALLOW_NEGATIVE_TRANSFER', 1)
 *      getDolGlobalString('STOCK_SUPPORTS_SERVICES')      ==>  getDolGlobalString('STOCK_SUPPORTS_SERVICES', '1')
 * A test that never leaves the flag "unset" cannot tell the difference, so this checks that the suite
 * pins the behaviour of an UNCONFIGURED installation (negative stock forbidden, services not stocked).
 *
 * Owner: 24i-3029 (Member 1)
 */

declare(strict_types=1);

namespace SQE\Mutation;

use Infection\Mutator\Definition;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorCategory;
use PhpParser\Node;

final class StockConfigDefaultFlip implements Mutator
{
    private const FLAGS = [
        'STOCK_ALLOW_NEGATIVE_TRANSFER',
        'STOCK_SUPPORTS_SERVICES',
        'STOCK_UPDATE_AWP_EVEN_WHEN_ENTRY_PRICE_IS_NULL',
        'INDEPENDANT_SUBPRODUCT_STOCK',
        'PRODUIT_SOUSPRODUITS',
    ];

    public static function getDefinition(): Definition
    {
        return new Definition(
            'BR-2: a stock configuration flag read with getDolGlobalInt/String() gets the default value 1 instead of 0/empty.',
            MutatorCategory::ORTHOGONAL_REPLACEMENT,
            'Add a test with the flag absent from the configuration (fresh installation).',
            <<<'DIFF'
                - if ($movestock && $qty < 0 && !getDolGlobalInt('STOCK_ALLOW_NEGATIVE_TRANSFER')) {
                + if ($movestock && $qty < 0 && !getDolGlobalInt('STOCK_ALLOW_NEGATIVE_TRANSFER', 1)) {
                DIFF,
        );
    }

    public function getName(): string
    {
        return 'SQE_StockConfigDefaultFlip';
    }

    public function canMutate(Node $node): bool
    {
        if (!$node instanceof Node\Expr\FuncCall || !$node->name instanceof Node\Name) {
            return false;
        }
        $fn = $node->name->toString();
        if (!in_array($fn, ['getDolGlobalInt', 'getDolGlobalString'], true) || count($node->args) !== 1) {
            return false;
        }
        $arg = $node->args[0];
        return $arg instanceof Node\Arg
            && $arg->value instanceof Node\Scalar\String_
            && in_array($arg->value->value, self::FLAGS, true);
    }

    /** @return iterable<Node\Expr\FuncCall> */
    public function mutate(Node $node): iterable
    {
        /** @var Node\Expr\FuncCall $node */
        $default = $node->name->toString() === 'getDolGlobalInt'
            ? new Node\Scalar\Int_(1)
            : new Node\Scalar\String_('1');

        yield new Node\Expr\FuncCall(
            $node->name,
            [$node->args[0], new Node\Arg($default)],
            $node->getAttributes(),
        );
    }
}

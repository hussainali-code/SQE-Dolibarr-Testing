<?php
/**
 * Custom mutator #1 — BR-1 (boundary: dispatch qty <= stock on hand)
 *
 * Fault model: a developer forgets that a dispatch is stored as a NEGATIVE quantity and compares the
 * stock with the signed value instead of its magnitude:
 *      $stock->real < abs($qty)     ==>     $stock->real < $qty
 * With qty = -31 and real = 30 the mutant computes 30 < -31 = false, so an over-dispatch is ACCEPTED.
 * No default Infection mutator removes a call to abs(), so this fault would otherwise go untested.
 *
 * Owner: 24i-3029 (Member 1)
 */

declare(strict_types=1);

namespace SQE\Mutation;

use Infection\Mutator\Definition;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorCategory;
use PhpParser\Node;

final class AbsQuantityRemoval implements Mutator
{
    public static function getDefinition(): Definition
    {
        return new Definition(
            'BR-1: replaces abs($qty) by $qty, i.e. compares stock with the signed (negative) dispatch quantity.',
            MutatorCategory::SEMANTIC_REDUCTION,
            'Add boundary tests where a dispatch exceeds stock by exactly one unit.',
            <<<'DIFF'
                - if ($product->stock_warehouse[$id]->real < abs($qty)) {
                + if ($product->stock_warehouse[$id]->real < $qty) {
                DIFF,
        );
    }

    public function getName(): string
    {
        return 'SQE_AbsQuantityRemoval';
    }

    public function canMutate(Node $node): bool
    {
        return $node instanceof Node\Expr\FuncCall
            && $node->name instanceof Node\Name
            && strtolower($node->name->toString()) === 'abs'
            && count($node->args) === 1
            && $node->args[0] instanceof Node\Arg
            && $node->args[0]->value instanceof Node\Expr\Variable
            && in_array($node->args[0]->value->name, ['qty', 'nbpiece'], true);
    }

    /** @return iterable<Node\Expr> */
    public function mutate(Node $node): iterable
    {
        /** @var Node\Expr\FuncCall $node */
        yield $node->args[0]->value;
    }
}

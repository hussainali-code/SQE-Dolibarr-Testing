<?php
/**
 * Custom mutator #3 — BR-3 (state of the stock line is driven by the movement direction)
 *
 * Dolibarr movement types: 0 = transfer IN, 1 = transfer OUT, 2 = OUT (dispatch), 3 = IN (receipt).
 * Fault model: a developer confuses the input and output code of the same family:
 *      0 <-> 1      and      2 <-> 3
 * applied to comparisons / assignments of a variable named $type, e.g.
 *      if ($type == 0 || $type == 3)     ==>   if ($type == 1 || $type == 3)   (AWP recomputed on an output)
 *      $type = 3;                        ==>   $type = 2;                       (API stores an IN as OUT)
 * Default mutators only do +1/-1 on integers (3 -> 4 is not even a valid type), so they do not model
 * this semantic swap.
 *
 * Owner: 24i-3029 (Member 1)
 */

declare(strict_types=1);

namespace SQE\Mutation;

use Infection\Mutator\Definition;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorCategory;
use PhpParser\Node;

final class MovementDirectionSwap implements Mutator
{
    private const SWAP = [0 => 1, 1 => 0, 2 => 3, 3 => 2];

    public static function getDefinition(): Definition
    {
        return new Definition(
            'BR-3: swaps an input movement type with the output type of the same family (0<->1, 2<->3).',
            MutatorCategory::ORTHOGONAL_REPLACEMENT,
            'Assert the stored type_mouvement and the AWP after both increases and decreases.',
            <<<'DIFF'
                - if ($type == 0 || $type == 3) {
                + if ($type == 1 || $type == 3) {
                DIFF,
        );
    }

    public function getName(): string
    {
        return 'SQE_MovementDirectionSwap';
    }

    public function canMutate(Node $node): bool
    {
        if ($node instanceof Node\Expr\BinaryOp\Equal || $node instanceof Node\Expr\BinaryOp\Identical) {
            return self::isTypeVar($node->left) && self::isTypeConst($node->right);
        }
        if ($node instanceof Node\Expr\Assign) {
            return self::isTypeVar($node->var) && self::isTypeConst($node->expr);
        }
        return false;
    }

    /** @return iterable<Node\Expr> */
    public function mutate(Node $node): iterable
    {
        if ($node instanceof Node\Expr\Assign) {
            yield new Node\Expr\Assign($node->var, self::swapped($node->expr), $node->getAttributes());
            return;
        }
        /** @var Node\Expr\BinaryOp $node */
        $class = get_class($node);
        yield new $class($node->left, self::swapped($node->right), $node->getAttributes());
    }

    private static function isTypeVar(Node $n): bool
    {
        return $n instanceof Node\Expr\Variable && $n->name === 'type';
    }

    private static function isTypeConst(Node $n): bool
    {
        return $n instanceof Node\Scalar\Int_ && array_key_exists($n->value, self::SWAP);
    }

    private static function swapped(Node\Scalar\Int_ $n): Node\Scalar\Int_
    {
        return new Node\Scalar\Int_(self::SWAP[$n->value], $n->getAttributes());
    }
}

<?php
/**
 * Custom mutator #4 — BR-4 (permission: only users with stock->creer may record a movement)
 *
 * Fault model: the permission check uses the READ right instead of the CREATE right:
 *      hasRight('stock', 'creer')   ==>   hasRight('stock', 'lire')
 * A read-only "Warehouse Viewer" would then be able to change stock. Only a test that uses a user
 * holding 'lire' but NOT 'creer' can kill this mutant (a user with no rights at all would still be
 * refused, so a weak negative test lets it survive).
 *
 * Owner: 24i-3029 (Member 1)
 */

declare(strict_types=1);

namespace SQE\Mutation;

use Infection\Mutator\Definition;
use Infection\Mutator\Mutator;
use Infection\Mutator\MutatorCategory;
use PhpParser\Node;

final class StockRightDowngrade implements Mutator
{
    private const DOWNGRADE = ['creer' => 'lire', 'write' => 'read', 'supprimer' => 'lire', 'delete' => 'read'];

    public static function getDefinition(): Definition
    {
        return new Definition(
            'BR-4: the permission checked for a stock change is downgraded from create/delete to read.',
            MutatorCategory::SEMANTIC_REDUCTION,
            'Test with a role that has the read right but not the create right and expect 403.',
            <<<'DIFF'
                - if (!DolibarrApiAccess::$user->hasRight('stock', 'creer')) {
                + if (!DolibarrApiAccess::$user->hasRight('stock', 'lire')) {
                DIFF,
        );
    }

    public function getName(): string
    {
        return 'SQE_StockRightDowngrade';
    }

    public function canMutate(Node $node): bool
    {
        if (!$node instanceof Node\Expr\MethodCall || !$node->name instanceof Node\Identifier) {
            return false;
        }
        if ($node->name->toString() !== 'hasRight' || count($node->args) < 2) {
            return false;
        }
        [$module, $perm] = [$node->args[0], $node->args[1]];
        return $module instanceof Node\Arg && $module->value instanceof Node\Scalar\String_
            && $module->value->value === 'stock'
            && $perm instanceof Node\Arg && $perm->value instanceof Node\Scalar\String_
            && isset(self::DOWNGRADE[$perm->value->value]);
    }

    /** @return iterable<Node\Expr\MethodCall> */
    public function mutate(Node $node): iterable
    {
        /** @var Node\Expr\MethodCall $node */
        $args = $node->args;
        $perm = $args[1]->value;
        $args[1] = new Node\Arg(new Node\Scalar\String_(self::DOWNGRADE[$perm->value], $perm->getAttributes()));
        yield new Node\Expr\MethodCall($node->var, $node->name, $args, $node->getAttributes());
    }
}

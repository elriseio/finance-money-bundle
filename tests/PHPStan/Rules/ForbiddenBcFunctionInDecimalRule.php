<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Forbids direct calls to `bcdiv`, `bcmod`, `bcscale` from anywhere in
 * the `Elrise\Finance\Bundle\Money\Decimal\` namespace except the
 * dedicated `Math` facade.
 *
 * The bundle's decimal engine (DE-002, ADR-0002) centralises BCMath
 * access behind `Decimal\Math` so the package can swap backends in a
 * single place and so all scale/bias/round behaviour stays
 * deterministic. Any direct `bcdiv` / `bcmod` / `bcscale` call from
 * `Decimal\Decimal`, `Decimal\RoundingMode`, or any future sibling
 * class bypasses the facade and re-opens the drift the engine is
 * meant to close.
 *
 * `bcadd`, `bcsub`, `bcmul`, and `bccomp` are not in the forbidden set
 * here because the engine currently routes them through `Math` and
 * the rule keeps its scope tight to the three functions the spec
 * names.
 *
 * The `Decimal\Math` facade itself calls `bcdiv` legitimately; the
 * rule permits it through the class-name allow-list.
 *
 * @implements Rule<FuncCall>
 */
final class ForbiddenBcFunctionInDecimalRule implements Rule
{
    private const FORBIDDEN = ['bcdiv', 'bcmod', 'bcscale'];

    private const FACADE = 'Elrise\\Finance\\Bundle\\Money\\Decimal\\Math';

    private const NAMESPACE_PREFIX = 'Elrise\\Finance\\Bundle\\Money\\Decimal';

    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    /**
     * @param FuncCall $node
     *
     * @return list<\PHPStan\Rules\RuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Name) {
            return [];
        }

        $functionName = strtolower($node->name->toString());
        if (!in_array($functionName, self::FORBIDDEN, true)) {
            return [];
        }

        $namespace = $scope->getNamespace();
        if ($namespace === null) {
            return [];
        }

        $namespacePrefix = self::NAMESPACE_PREFIX;
        if ($namespace !== $namespacePrefix && !str_starts_with($namespace, $namespacePrefix . '\\')) {
            return [];
        }

        $classReflection = $scope->getClassReflection();
        if ($classReflection !== null && $classReflection->getName() === self::FACADE) {
            return [];
        }

        $message = sprintf(
            'Direct call to %s() is forbidden in the %s namespace; route it through Decimal\\Math.',
            $functionName,
            $namespace,
        );

        return [
            RuleErrorBuilder::message($message)
                ->identifier('elriseMoney.forbiddenBcFunction')
                ->build(),
        ];
    }
}

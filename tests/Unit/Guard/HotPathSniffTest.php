<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Guard;

use PHP_CodeSniffer\Config;
use PHP_CodeSniffer\Files\DummyFile;
use PHP_CodeSniffer\Ruleset;
use PHPUnit\Framework\TestCase;

/**
 * Behavioural tests for the bundle's hot-path PHPCS sniffs (DE-006).
 *
 * Each test runs the sniff against an in-memory fixture, supplies
 * the `phpcs_input_file:` directive so the sniff sees the correct
 * hot-path filename, and asserts the number of `addError` calls
 * matches the contract.
 *
 * Why in-process instead of `vendor/bin/phpcs` shell-outs?
 *  - faster (no `proc_open` cycle per assertion);
 *  - removes CI flakiness from global `installed_paths` state;
 *  - keeps the test surface self-contained.
 */
final class HotPathSniffTest extends TestCase
{
    private const NO_FLOAT_SNIFF = 'Money\\Sniffs\\HotPath\\NoFloatOnMoneyHotPathSniff';

    private const IMMUTABILITY_SNIFF = 'Money\\Sniffs\\HotPath\\ImmutabilityGuardSniff';

    public function testFloatSniffFailsOnBrokenSample(): void
    {
        $code = "phpcs_input_file: src/Decimal/HasFloat.php\n" . <<<'PHP'
            <?php

            declare(strict_types=1);

            final class HasFloat
            {
                public float $amount;

                private float $rate;

                public function compute(float $input, ?float $optional = null): float
                {
                    return $input;
                }

                public function union(float|int $value): float|null
                {
                    return $value;
                }
            }
            PHP;

        $errors = $this->runSniff($code, self::NO_FLOAT_SNIFF);

        self::assertGreaterThan(
            0,
            $errors,
            'NoFloatOnMoneyHotPathSniff must report at least one FloatFound error on a fixture that uses float parameters, return types, properties, nullable, and union types.',
        );
    }

    public function testFloatSniffPassesOnCleanSample(): void
    {
        $code = "phpcs_input_file: src/Decimal/GoodMoney.php\n" . <<<'PHP'
            <?php

            declare(strict_types=1);

            final readonly class GoodMoney
            {
                public function __construct(
                    private string $amount,
                    private int $scale,
                )
                {
                }

                public function amount(): string
                {
                    return $this->amount;
                }

                public function scale(): int
                {
                    return $this->scale;
                }
            }
            PHP;

        $errors = $this->runSniff($code, self::NO_FLOAT_SNIFF);

        self::assertSame(
            0,
            $errors,
            'NoFloatOnMoneyHotPathSniff must report zero errors on a clean fixture (no float anywhere).',
        );
    }

    public function testImmutabilityGuardFailsOnBrokenSample(): void
    {
        $code = "phpcs_input_file: src/Money.php\n" . <<<'PHP'
            <?php

            declare(strict_types=1);

            class BrokenImmutabilityVo
            {
                public string $mutableAmount;

                public function setAmount(string $value): void
                {
                    $this->mutableAmount = $value;
                }
            }
            PHP;

        $errors = $this->runSniff($code, self::IMMUTABILITY_SNIFF);

        self::assertGreaterThan(
            0,
            $errors,
            'ImmutabilityGuardSniff must report at least one error on a fixture that is missing final/readonly and exposes a public setter.',
        );
    }

    public function testImmutabilityGuardPassesOnCleanSample(): void
    {
        $code = "phpcs_input_file: src/Decimal/GoodMoney.php\n" . <<<'PHP'
            <?php

            declare(strict_types=1);

            final readonly class GoodMoney
            {
                public function __construct(
                    private string $amount,
                    private int $scale,
                )
                {
                }

                public function amount(): string
                {
                    return $this->amount;
                }
            }
            PHP;

        $errors = $this->runSniff($code, self::IMMUTABILITY_SNIFF);

        self::assertSame(
            0,
            $errors,
            'ImmutabilityGuardSniff must report zero errors on a final readonly class with readonly properties and no public setters.',
        );
    }

    /**
     * @return int total `addError` count across the parsed file
     */
    private function runSniff(string $code, string $sniffClass): int
    {
        require_once $this->phpCodesnifferAutoload();

        if (!defined('PHP_CODESNIFFER_VERBOSITY')) {
            define('PHP_CODESNIFFER_VERBOSITY', 0);
        }
        if (!defined('PHP_CODESNIFFER_CBF')) {
            define('PHP_CODESNIFFER_CBF', false);
        }

        // Ensure PHPCS's token constants are loaded. The autoloader alone
        // does not include Util\Tokens, but the sniffs reference T_* via
        // its file-scope `define()` calls.
        if (!defined('T_NULLABLE')) {
            require_once dirname($this->phpCodesnifferAutoload()) . '/src/Util/Tokens.php';
        }

        // Register the bundle-local `Money` standard via an absolute path
        // before any Config is constructed. Without this, Standards::
        // getInstalledStandardPath('Money') returns null (no global
        // PHPCS config is read here), and PHP 8+ throws ValueError
        // "Path must not be empty" from file_get_contents('') when
        // Ruleset tries to load the unresolved standard.
        Config::setConfigData('installed_paths', $this->rulesPath(), true);

        $config = new Config([], false);
        $config->standards = ['Money'];
        $config->extensions = ['php' => 'PHP'];
        $config->showSources = true;

        $ruleset = new Ruleset($config);

        $file = new DummyFile($code, $ruleset, $config);
        $file->process();

        if (getenv('DEBUG_SNIFF')) {
            fwrite(STDERR, 'filename=' . $file->getFilename() . PHP_EOL);
            fwrite(STDERR, 'errors=' . $file->getErrorCount() . PHP_EOL);
        }

        return $file->getErrorCount();
    }

    private function phpCodesnifferAutoload(): string
    {
        $autoload = dirname(__DIR__, 3) . '/vendor/squizlabs/php_codesniffer/autoload.php';
        if (!is_file($autoload)) {
            throw new \RuntimeException(sprintf(
                'PHP_CodeSniffer autoloader not found at %s; install via `composer install`.',
                $autoload,
            ));
        }

        return $autoload;
    }

    /**
     * Absolute path to the directory that contains the `Money` PHPCS
     * standard (must be set as `installed_paths` so Standards::getInstalledStandardPath
     * resolves the standard without depending on the global
     * `vendor/squizlabs/php_codesniffer/CodeSniffer.conf` file).
     */
    private function rulesPath(): string
    {
        $projectRoot = dirname(__DIR__, 3);

        return $projectRoot . '/tests/Rules';
    }
}

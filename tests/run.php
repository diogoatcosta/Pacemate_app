<?php
declare(strict_types=1);

/**
 * Test runner.   php tests/run.php            all suites
 *                php tests/run.php Unit       one folder (Unit, Integration, Http)
 *                php tests/run.php Registration   only classes whose name contains the text
 * Exit code 0 = everything passed.
 */
require __DIR__ . '/bootstrap.php';

use Tests\AssertionFailed;
use Tests\Fixtures;

$filter = $argv[1] ?? '';
$suites = ['Unit', 'Integration', 'Http'];

try {
    Fixtures::buildSchema();
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot prepare the test database: {$e->getMessage()}\nRun scripts/test.sh, or create it with: createdb pacemate_test\n");
    exit(2);
}

$passed = $failed = 0;
$failures = [];
$started = microtime(true);

foreach ($suites as $suite) {
    $files = glob(__DIR__ . "/$suite/*Test.php") ?: [];
    sort($files);
    foreach ($files as $file) {
        require_once $file;
        $class = "Tests\\$suite\\" . basename($file, '.php');
        if ($filter !== '' && $filter !== $suite && stripos($class, $filter) === false) continue;

        echo "\n$suite / " . basename($file, 'Test.php') . "\n";
        foreach (get_class_methods($class) as $method) {
            if (!str_starts_with($method, 'test')) continue;
            $label = trim(strtolower((string)preg_replace('/(?<!^)[A-Z]/', ' $0', substr($method, 4))));
            try {
                if ($suite !== 'Unit') Fixtures::clean();
                $case = new $class();
                $case->setUp();
                $case->$method();
                $passed++;
                echo "  \033[32m✓\033[0m $label\n";
            } catch (Throwable $e) {
                $failed++;
                $where = $e instanceof AssertionFailed ? '' : get_class($e) . ': ';
                $failures[] = "$class::$method\n    $where{$e->getMessage()}\n    at " . basename($e->getFile()) . ':' . $e->getLine();
                echo "  \033[31m✗\033[0m $label\n";
            }
        }
    }
}

printf("\n%d passed, %d failed (%.1fs)\n", $passed, $failed, microtime(true) - $started);
if ($failures) {
    echo "\nFAILURES\n" . implode("\n\n", $failures) . "\n";
    exit(1);
}
exit($passed > 0 ? 0 : 3);

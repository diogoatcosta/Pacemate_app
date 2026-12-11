<?php
declare(strict_types=1);

/**
 * Test environment. Safety first: the tests wipe and recreate the tables, so they REFUSE to run
 * unless the database name contains "test". Your development and production data are never touched.
 */
$dbName = getenv('TEST_DB_NAME') ?: 'pacemate_test';
if (stripos($dbName, 'test') === false) {
    fwrite(STDERR, "Refusing to run: database \"$dbName\" does not look like a test database.\n");
    exit(2);
}
putenv("DB_NAME=$dbName");
$_ENV['DB_NAME'] = $dbName;
putenv('DB_SCHEMA=public');
// Assignment 3: tests never call the real TrailSense. Tests that need it start a stub and point here.
putenv('TRAILSENSE_API_URL=off');
putenv('PARTNER_KEY_TRAILSENSE=test-partner-key-0123456789');
$_ENV['DB_SCHEMA'] = 'public';

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/support/TestCase.php';
require __DIR__ . '/support/Fixtures.php';
require __DIR__ . '/support/Env.php';
require __DIR__ . '/support/HttpClient.php';
require __DIR__ . '/support/FakeTrailSense.php';

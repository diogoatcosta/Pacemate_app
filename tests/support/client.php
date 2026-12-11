<?php
// Child process used by the concurrency test: logs in and tries to join one run at a chosen instant.
// usage: php client.php <baseUrl> <email> <activityId> <startAtMicrotime>
declare(strict_types=1);
require __DIR__ . '/HttpClient.php';

[, $base, $email, $activity, $startAt] = $argv;
$client = new Tests\HttpClient($base);
$client->login($email);
while (microtime(true) < (float)$startAt) usleep(200);   // everybody fires at the same moment
$r = $client->post("/activities/$activity/registrations");
echo $r['status'];

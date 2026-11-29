<?php declare(strict_types=1);

// Idempotent: makes sure a full-access panel user for the UI tests exists.
// Run inside the container: php tests/e2e/support/create-admin.php

use App\Domain\Casts\User\Status;
use App\Domain\Models\User;
use App\Domain\Service\User\GroupService;
use App\Domain\Service\User\UserService;

chdir(dirname(__DIR__, 3));
require 'vendor/autoload.php';
require SRC_DIR . '/bootstrap.php';

$c = $app->getContainer();
$username = getenv('E2E_USER') ?: 'e2e';
$password = getenv('E2E_PASSWORD') ?: 'e2e-pass-12345';

$c->get(UserService::class); // boots Eloquent
$user = User::firstWhere(['username' => $username]);

if (!$user) {
    preg_match_all("/setName\\('(cup:[^']+)'\\)/", file_get_contents(SRC_DIR . '/routes.php'), $m);
    $group = $c->get(GroupService::class)->create(['title' => 'E2E', 'access' => array_values(array_unique($m[1]))]);
    $c->get(UserService::class)->create([
        'username' => $username,
        'email' => $username . '@example.com',
        'password' => $password,
        'status' => Status::WORK,
        'group_uuid' => $group->uuid,
    ]);
}

echo "ok {$username}\n";

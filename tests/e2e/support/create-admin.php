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
preg_match_all("/setName\\('(cup:[^']+)'\\)/", file_get_contents(SRC_DIR . '/routes.php'), $m);
$access = array_values(array_unique($m[1]));

// the group is made again when the user has none (the demo data script deletes the groups) or misses a route
$group = $user ? \App\Domain\Models\UserGroup::firstWhere(['uuid' => $user->group_uuid]) : null;

if (!$group) {
    $group = $c->get(GroupService::class)->create(['title' => 'E2E ' . bin2hex(random_bytes(3)), 'access' => $access]);
} elseif (array_diff($access, (array) $group->access)) {
    $group->access = $access;
    $group->save();
}

if (!$user) {
    $c->get(UserService::class)->create([
        'username' => $username,
        'email' => $username . '@example.com',
        'password' => $password,
        'status' => Status::WORK,
        'group_uuid' => $group->uuid,
    ]);
} elseif ($user->group_uuid !== $group->uuid) {
    $user->group_uuid = $group->uuid;
    $user->save();
}

echo "ok {$username}\n";

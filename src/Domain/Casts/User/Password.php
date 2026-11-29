<?php declare(strict_types=1);

namespace App\Domain\Casts\User;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

class Password implements CastsAttributes
{
    public function get($model, string $key, mixed $value, array $attributes): string
    {
        return $value;
    }

    public function set($model, string $key, mixed $value, array $attributes): string
    {
        if ($value) {
            // the tests make and check hundreds of passwords: at the cost of a real one that is ~130 ms each way
            // (a hash carries its own cost, so a check of a cheap one is cheap too; real hashes are never touched)
            $options = !empty($_ENV['TEST']) ? ['memory_cost' => 8, 'time_cost' => 1, 'threads' => 1] : [];

            return password_hash($value, PASSWORD_ARGON2ID, $options);
        }

        return $model->password;
    }
}

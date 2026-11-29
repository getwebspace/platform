<?php declare(strict_types=1);

namespace App\Domain\Models;

use App\Domain\Casts\AddressUrl;
use App\Domain\Casts\Boolean;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property string $uuid
 * @property string $title
 * @property string $address
 * @property string $template
 * @property string $templateFile
 * @property bool $authorSend
 * @property array $origin
 * @property array $mailto
 * @property string $duplicate
 * @property Collection<FormData> $entries
 */
class Form extends Model
{
    use HasUuids;

    protected $table = 'form';

    protected $primaryKey = 'uuid';

    public const CREATED_AT = null;
    public const UPDATED_AT = null;

    protected $fillable = [
        'title',
        'address',
        'template',
        'templateFile',
        'authorSend',
        'origin',
        'mailto',
        'duplicate',
    ];

    protected $guarded = [];

    protected $casts = [
        'title' => 'string',
        'address' => AddressUrl::class,
        'template' => 'string',
        'templateFile' => 'string',
        'authorSend' => Boolean::class,
        'origin' => 'string',
        'mailto' => 'string',
        'duplicate' => 'string',
    ];

    protected $attributes = [
        'title' => '',
        'address' => '',
        'template' => '',
        'templateFile' => '',
        'authorSend' => false,
        'origin' => '',
        'mailto' => '',
        'duplicate' => '',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(FormData::class, 'form_uuid', 'uuid');
    }

    protected function origin(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => static::lines($value),
        );
    }

    protected function mailto(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => static::lines($value),
        );
    }

    /**
     * A list kept as a text: a line each; an older record may hold a JSON array of the lines (`["a@b.c"]`)
     *
     * @return array<int, string>
     */
    protected static function lines(mixed $value): array
    {
        $value = trim((string) $value);

        if (str_starts_with($value, '[') && is_array($decoded = json_decode($value, true))) {
            return array_values(array_map('strval', $decoded));
        }

        return explode(PHP_EOL, $value);
    }
}

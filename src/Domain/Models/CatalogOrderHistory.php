<?php declare(strict_types=1);

namespace App\Domain\Models;

use App\Domain\Casts\Json;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One save of an order in the panel
 *
 * @property string                         $uuid
 * @property string                         $order_uuid
 * @property null|string                    $user_uuid
 * @property string                         $event   create | update | status
 * @property array<string, array{0: mixed, 1: mixed}> $changes field => [before, after]
 * @property \DateTime                      $date
 */
class CatalogOrderHistory extends Model
{
    use HasUuids;

    protected $table = 'catalog_order_history';

    protected $primaryKey = 'uuid';

    public const CREATED_AT = 'date';
    public const UPDATED_AT = null;

    protected $fillable = ['order_uuid', 'user_uuid', 'event', 'changes'];

    protected $casts = [
        'event' => 'string',
        'changes' => Json::class,
        'date' => 'datetime',
    ];

    protected $attributes = [
        'event' => 'update',
        'changes' => '{}',
        'date' => 'now',
    ];
}

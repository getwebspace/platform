<?php declare(strict_types=1);

namespace App\Domain\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An application that registered itself to sign users in (RFC 7591), see App\Application\OAuth
 *
 * @property string $uuid
 * @property string $name
 * @property array  $redirect_uris
 */
class OAuthClient extends Model
{
    use HasUuids;

    protected $table = 'oauth_client';

    protected $primaryKey = 'uuid';

    public const CREATED_AT = 'date';
    public const UPDATED_AT = null;

    protected $fillable = ['name', 'redirect_uris'];

    protected $casts = ['redirect_uris' => 'array'];
}

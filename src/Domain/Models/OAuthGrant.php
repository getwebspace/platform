<?php declare(strict_types=1);

namespace App\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A one time authorization code or a refresh token; only its hash is stored
 *
 * @property string    $hash
 * @property string    $type
 * @property string    $client_uuid
 * @property string    $user_uuid
 * @property array     $data
 * @property \DateTime $expires
 */
class OAuthGrant extends Model
{
    protected $table = 'oauth_grant';

    protected $primaryKey = 'hash';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['hash', 'type', 'client_uuid', 'user_uuid', 'data', 'expires'];

    protected $hidden = ['hash', 'data'];

    protected $casts = ['data' => 'array', 'expires' => 'datetime'];
}

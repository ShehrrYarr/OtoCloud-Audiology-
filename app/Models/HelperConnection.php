<?php

namespace App\Models;

use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** A computer that may send device tests to this lab. Deleting it stops that computer at once. */
class HelperConnection extends Model
{
    use BelongsToLab;

    protected $fillable = ['lab_id', 'name', 'token_hash', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /**
     * Creates a connection and returns the code to paste into the helper: the address to
     * send to and the secret, joined by "#".
     */
    public static function issue(string $name): string
    {
        $token = 'otc_'.Str::random(40);
        self::create(['name' => $name, 'token_hash' => hash('sha256', $token)]);

        return url('/api/helper').'#'.$token;
    }

    public static function findByToken(?string $token): ?self
    {
        return $token ? self::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    /** Patient data and codes only travel encrypted, except on the developer's own computer. */
    public static function isSafe(Request $request): bool
    {
        return $request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1'], true);
    }
}

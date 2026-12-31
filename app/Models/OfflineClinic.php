<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A lab's offline laptop: the PIN used on it and the key it syncs with. Not tenant-scoped,
 * because the laptop's requests are recognised by the key before any lab is known.
 */
class OfflineClinic extends Model
{
    public const SETUP_CODE_HOURS = 48;

    protected $fillable = [
        'lab_id', 'pin_hash', 'pin_set_at', 'setup_code_hash', 'setup_code_expires_at',
        'token_hash', 'laptop_name', 'laptop_version', 'set_up_at', 'last_sync_at',
    ];

    protected $hidden = ['pin_hash', 'setup_code_hash', 'token_hash'];

    protected function casts(): array
    {
        return [
            'pin_set_at' => 'datetime', 'setup_code_expires_at' => 'datetime',
            'set_up_at' => 'datetime', 'last_sync_at' => 'datetime',
        ];
    }

    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }

    public static function of(Lab|int $lab): self
    {
        return self::firstOrCreate(['lab_id' => $lab instanceof Lab ? $lab->id : $lab])->refresh();
    }

    public function setPin(string $pin): void
    {
        $this->update(['pin_hash' => Hash::make($pin), 'pin_set_at' => now()]);
    }

    /** @return list<mixed> validation rules for a new PIN */
    public static function pinRules(): array
    {
        return ['required', 'string', 'regex:/^\d{6}$/', function ($attribute, $value, $fail) {
            // The first numbers anyone would try.
            if (preg_match('/^(\d)\1{5}$/', $value) || str_contains('01234567890', $value) || str_contains('09876543210', $value)) {
                $fail('This PIN is too easy to guess. Choose another one.');
            }
        }];
    }

    /** A one-time code for setting up a laptop: the website's address and a secret, joined by "#". */
    public function newSetupCode(): string
    {
        $secret = 'set_'.Str::random(32);
        $this->update(['setup_code_hash' => hash('sha256', $secret), 'setup_code_expires_at' => now()->addHours(self::SETUP_CODE_HOURS)]);

        return url('/api/offline').'#'.$secret;
    }

    public static function bySetupCode(?string $secret): ?self
    {
        return $secret ? self::where('setup_code_hash', hash('sha256', $secret))->where('setup_code_expires_at', '>', now())->first() : null;
    }

    public static function byToken(?string $token): ?self
    {
        return $token ? self::where('token_hash', hash('sha256', $token))->first() : null;
    }

    /** The code works once. A laptop that was set up before stops syncing from here on. */
    public function connectLaptop(string $name, ?string $version): string
    {
        $token = 'lap_'.Str::random(48);
        $this->update([
            'token_hash' => hash('sha256', $token), 'setup_code_hash' => null, 'setup_code_expires_at' => null,
            'laptop_name' => Str::limit($name, 77), 'laptop_version' => $version, 'set_up_at' => now(), 'last_sync_at' => null,
        ]);

        return $token;
    }

    public function hasLaptop(): bool
    {
        return $this->token_hash !== null;
    }

    /** The laptop is used for another clinic now. "set_up_at" stays: changes are still noted for the next laptop. */
    public function disconnectLaptop(): void
    {
        $this->update(['token_hash' => null, 'laptop_name' => null, 'laptop_version' => null, 'last_sync_at' => null]);
    }
}

<?php

namespace App\Domain\Audit;

use App\Models\AuditLog;
use App\Models\Owner;
use App\Models\OwnerAuditLog;
use App\Support\Crypto\KeyRing;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Pencatat log audit berantai (tamper-evident).
 *
 * hash = HMAC-SHA256(kunci audit perusahaan, prev_hash | SHA-256(JSON kanonik baris)).
 * Konteks tidak boleh berisi PII mentah: hanya nama kolom, jumlah, jenis, dan ID.
 * Data identitas yang perlu dikorelasikan (IP, NIP/email saat login gagal) disimpan sebagai HMAC.
 */
class AuditLogger
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Kunci konteks yang tidak pernah disimpan nilainya walau terkirim tidak sengaja. */
    private const FORBIDDEN_KEYS = [
        'password', 'token', 'secret', 'nik', 'npwp', 'phone', 'address', 'email', 'birth_date',
        'bank_account_no', 'bank_account_name', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relation',
        'latitude', 'longitude', 'device_info', 'reason', 'note', 'ip',
    ];

    private const MAX_STRING = 191;

    public function __construct(private readonly KeyRing $keys) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(string $event, ?Model $subject = null, array $context = [], ?Authenticatable $actor = null): AuditLog
    {
        $model = $this->modelClass();
        $actor ??= $this->currentActor();

        $attributes = [
            'occurred_at' => CarbonImmutable::now()->format('Y-m-d H:i:s.u'),
            'event' => Str::limit($event, 64, ''),
            'channel' => $this->channel(),
            'actor_type' => $actor === null ? null : ($actor instanceof Owner ? 'owner' : 'user'),
            'actor_id' => $actor?->getAuthIdentifier(),
            'subject_type' => $subject === null ? null : $subject->getMorphClass(),
            'subject_id' => $subject === null ? null : (string) $subject->getKey(),
            'context' => $this->sanitize($context) ?: null,
            'ip_hash' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : $this->identifierHash('ip', (string) request()->ip()),
        ];

        $template = new $model;
        $connection = DB::connection($template->getConnectionName());

        $id = $connection->transaction(function () use ($connection, $template, $attributes): int {
            $table = $connection->table($template->getTable());
            $previous = $table->clone()->orderByDesc('id')->lockForUpdate()->value('hash');

            $attributes['prev_hash'] = $previous ?? self::GENESIS;
            $attributes['hash'] = self::computeHash($attributes, $this->keys->key(KeyRing::PURPOSE_AUDIT));

            // Ditulis lewat query builder agar nilai yang di-hash sama persis dengan yang tersimpan.
            return (int) $table->clone()->insertGetId([
                ...$attributes,
                'context' => $attributes['context'] === null ? null : json_encode($attributes['context'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]);
        });

        return $model::query()->findOrFail($id);
    }

    /**
     * HMAC sebuah identitas (IP, NIP, email) agar kejadian bisa dikaitkan tanpa menyimpan nilai aslinya.
     */
    public function identifierHash(string $kind, #[SensitiveParameter] ?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return hash_hmac('sha256', $kind.'|'.mb_strtolower(trim($value)), $this->keys->key(KeyRing::PURPOSE_AUDIT));
    }

    /**
     * @param  array<string, mixed>  $row  kolom baris (context berupa array atau JSON)
     */
    public static function computeHash(array $row, string $key): string
    {
        $context = $row['context'] ?? null;
        if (is_string($context)) {
            $context = json_decode($context, true);
        }

        $canonical = self::canonicalJson([
            'occurred_at' => CarbonImmutable::parse($row['occurred_at'])->format('Y-m-d H:i:s.u'),
            'event' => $row['event'],
            'channel' => $row['channel'],
            'actor_type' => $row['actor_type'],
            'actor_id' => $row['actor_id'] === null ? null : (int) $row['actor_id'],
            'subject_type' => $row['subject_type'],
            'subject_id' => $row['subject_id'] === null ? null : (string) $row['subject_id'],
            'context' => $context ?: null,
            'ip_hash' => $row['ip_hash'],
        ]);

        return hash_hmac('sha256', $row['prev_hash'].'|'.hash('sha256', $canonical), $key);
    }

    private static function canonicalJson(mixed $value): string
    {
        return json_encode(self::sortKeys($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sortKeys(...), $value);
    }

    /**
     * @param  array<array-key, mixed>  $context
     * @return array<array-key, mixed>
     */
    private function sanitize(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && in_array(Str::lower($key), self::FORBIDDEN_KEYS, true)) {
                continue;
            }

            $clean[$key] = match (true) {
                is_array($value) => $this->sanitize($value),
                is_string($value) => Str::limit($value, self::MAX_STRING, ''),
                is_int($value), is_bool($value), $value === null => $value,
                is_float($value) => (string) $value,
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
                default => null,
            };
        }

        return $clean;
    }

    /**
     * @return class-string<AuditLog>
     */
    private function modelClass(): string
    {
        return tenancy()->initialized ? AuditLog::class : OwnerAuditLog::class;
    }

    private function currentActor(): ?Authenticatable
    {
        $guards = tenancy()->initialized ? ['web', 'sanctum'] : ['owner'];
        foreach ($guards as $guard) {
            $user = Auth::guard($guard)->user();
            if ($user !== null) {
                return $user;
            }
        }

        return null;
    }

    private function channel(): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return 'console';
        }

        return request()->is('api/*') ? 'api' : 'web';
    }
}

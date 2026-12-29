<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'mstrs_users';

    /** @var array<string, true>|null */
    private ?array $cachedModuleKeys = null;

    /** @var array<int, int>|null */
    private ?array $cachedLocationIds = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'department_id',
        'location_id',
        'role_id',
        'branch_id',
        'active',
        'is_admin',
        'position',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'active' => 'boolean',
        'is_admin' => 'boolean',
        'department_id' => 'integer',
        'location_id' => 'integer',
        'branch_id' => 'integer',
    ];

    public function modules()
    {
        return $this->hasMany(UserModule::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function locations()
    {
        return $this->belongsToMany(Location::class, 'mstrs_user_locations', 'user_id', 'location_id')
            ->withPivot('is_primary')
            ->withTimestamps()
            ->orderByDesc('mstrs_user_locations.is_primary')
            ->orderBy('mstrs_locations.name');
    }

    /**
     * Daftar ID area/lokasi yang dipegang user (di-memoize agar bebas N+1 query).
     *
     * @return array<int, int>
     */
    public function assignedLocationIds(): array
    {
        if ($this->cachedLocationIds === null) {
            if ($this->relationLoaded('locations')) {
                $ids = $this->locations->pluck('id')->map(fn ($id) => (int) $id)->all();
            } else {
                $ids = DB::table('mstrs_user_locations')
                    ->where('user_id', $this->id)
                    ->orderByDesc('is_primary')
                    ->orderBy('id')
                    ->pluck('location_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }

            if ($ids === [] && $this->location_id) {
                $ids = [(int) $this->location_id];
            }

            $this->cachedLocationIds = array_values(array_unique(array_filter($ids, fn ($id) => $id > 0)));
        }

        return $this->cachedLocationIds;
    }

    public function hasAssignedLocations(): bool
    {
        return $this->assignedLocationIds() !== [];
    }

    public function hasLocation(?int $locationId): bool
    {
        if (! $locationId) {
            return false;
        }

        return in_array((int) $locationId, $this->assignedLocationIds(), true);
    }

    public function primaryLocationId(): ?int
    {
        $ids = $this->assignedLocationIds();

        return $ids[0] ?? ($this->location_id ? (int) $this->location_id : null);
    }

    /**
     * Sinkronisasi multi-lokasi user pada pivot `mstrs_user_locations` dan cache kolom `location_id`.
     *
     * @param  array<int, int|string>  $locationIds
     */
    public function syncLocations(array $locationIds, ?int $primaryId = null): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $locationIds), fn ($id) => $id > 0)));
        $primary = ($primaryId && in_array($primaryId, $cleanIds, true)) ? $primaryId : ($cleanIds[0] ?? null);

        $syncPayload = [];
        foreach ($cleanIds as $locId) {
            $syncPayload[$locId] = ['is_primary' => $primary !== null && $locId === $primary];
        }

        $this->locations()->sync($syncPayload);

        if ((int) ($this->location_id ?? 0) !== (int) ($primary ?? 0)) {
            $this->forceFill(['location_id' => $primary])->save();
        }

        $this->unsetRelation('locations');
        $this->cachedLocationIds = $cleanIds;
    }

    /**
     * @return array<int, string>
     */
    public function assignedLocationNames(): array
    {
        if ($this->relationLoaded('locations')) {
            $names = $this->locations->pluck('name')->filter()->values()->all();
            if ($names !== []) {
                return $names;
            }
        }

        $ids = $this->assignedLocationIds();
        if ($ids === []) {
            return [];
        }

        if (count($ids) === 1 && $this->relationLoaded('location') && $this->location && (int) $this->location->id === $ids[0]) {
            return [$this->location->name];
        }

        return Location::whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
    }

    public function assignedLocationSummary(int $maxNames = 2): string
    {
        $names = $this->assignedLocationNames();
        if ($names === []) {
            return '';
        }

        if (count($names) <= $maxNames) {
            return implode(', ', $names);
        }

        $shown = array_slice($names, 0, $maxNames);
        $rest = count($names) - count($shown);

        return implode(', ', $shown)." (+{$rest} lainnya)";
    }

    public function myMachinesQuery()
    {
        $locIds = $this->assignedLocationIds();

        return Machine::query()->when(! $this->is_admin && $locIds !== [], function ($q) use ($locIds) {
            $q->whereIn('location_id', $locIds);
        });
    }

    public function hasModule(string $key): bool
    {
        if ($this->is_admin) {
            return true;
        }

        if ($this->cachedModuleKeys === null) {
            $keys = $this->relationLoaded('modules')
                ? $this->modules->pluck('module')->all()
                : $this->modules()->pluck('module')->all();
            $this->cachedModuleKeys = array_fill_keys($keys, true);
        }

        return isset($this->cachedModuleKeys[$key]);
    }

    public function clearModuleCache(): void
    {
        $this->cachedModuleKeys = null;
    }

    public function clearLocationCache(): void
    {
        $this->cachedLocationIds = null;
    }

    public function refresh()
    {
        $this->cachedModuleKeys = null;
        $this->cachedLocationIds = null;

        return parent::refresh();
    }

    public function accessRole()
    {
        return $this->belongsTo(AccessRole::class, 'role_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function setUsernameAttribute(?string $value): void
    {
        $this->attributes['username'] = $value === null ? null : mb_strtolower(trim($value));
    }

    public function setEmailAttribute(?string $value): void
    {
        $trimmed = $value === null ? null : mb_strtolower(trim($value));
        $this->attributes['email'] = $trimmed === '' ? null : $trimmed;
    }

    public function getRoleAttribute($legacy)
    {
        return $this->is_admin ? 'admin' : 'user';
    }
}

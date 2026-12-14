<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory;

    protected $fillable = ['name', 'username', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['active' => true, 'access_version' => 1, 'must_change_password' => false];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'must_change_password' => 'boolean', 'access_version' => 'integer'];
    }

    public function setUsernameAttribute(string $value): void
    {
        $this->attributes['username'] = Str::lower(trim($value));
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class);
    }

    public function hasPermission(string $code, ?int $establishmentId = null): bool
    {
        $scope = $establishmentId ?? $this->establishment_id;
        if (! $this->active || ! DB::table('user_establishment')->join('establishments', 'establishments.id', '=', 'user_establishment.establishment_id')
            ->where('user_id', $this->id)->where('establishment_id', $scope)->where('user_establishment.active', true)->where('establishments.active', true)->exists()) {
            return false;
        }
        $permission = DB::table('permissions')->where('code', $code)->value('id');
        if (! $permission) {
            return false;
        }
        $effect = DB::table('permission_user')->where('user_id', $this->id)->where('permission_id', $permission)->where('establishment_id', $scope)->value('effect');
        if ($effect !== null) {
            return $effect === 'allow';
        }

        return DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->join('permission_role', 'permission_role.role_id', '=', 'roles.id')
            ->where('user_id', $this->id)->where('establishment_id', $scope)->where('roles.active', true)->where('permission_id', $permission)->exists();
    }
}

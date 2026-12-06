<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
  use HasApiTokens, HasFactory, Notifiable;

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'name',
    'julukan',
    'isActive',
    'idRole',
    'wa',
    'email',
    'password',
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
    'password' => 'hashed',
  ];

  // ===== Role Helpers =====
  public function isSuperAdmin() { return (int) $this->idRole === 1; }
  public function isAdmin()      { return (int) $this->idRole === 2; }
  public function isBendahara()  { return (int) $this->idRole === 3; }
  public function isTeknisi()    { return (int) $this->idRole === 4; }
  public function isPelanggan()  { return (int) $this->idRole === 5; }
  public function isKolektor()   { return (int) $this->idRole === 6; }
  public function isTeknisiKolektor() { return (int) $this->idRole === 7; }
  public function hasRole(...$roles) { return in_array((int) $this->idRole, $roles); }

  public function getRoleNameAttribute(): string
  {
    return match ((int) $this->idRole) {
      1 => 'Super Admin',
      2 => 'Admin',
      3 => 'Bendahara',
      4 => 'Teknisi',
      5 => 'Pelanggan',
      6 => 'Kolektor',
      7 => 'Teknisi & Kolektor',
      default => 'Lainnya',
    };
  }

  public function user_detail()
  {
    return $this->hasOne(Lamtim_user_details::class, 'idUser', 'id');
  }
  public function user_mikrotik()
  {
    return $this->hasOne(Lamtim_user_mikrotik_details::class, 'idUser', 'id');
  }
  public function tagihans()
  {
    return $this->hasMany(Lamtim_tagihans::class, 'idUser', 'id');
  }
  public function fotos()
  {
    return $this->hasMany(Lamtim_foto::class, 'idPelanggan', 'id');
  }
}

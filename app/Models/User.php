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
        'telegram_link_token_hash',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'telegram_link_expires_at' => 'datetime',
        'telegram_link_verified_at' => 'datetime',
    ];
    protected $primaryKey = 'user_id';

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

public function linkedAccounts()
{
    return $this->hasMany(LinkedAccount::class, 'user_id', 'user_id');
}

public function bills()
{
    return $this->hasMany(Bill::class, 'user_id', 'user_id');
}

public function notifications()
{
    return $this->hasMany(Notification::class, 'user_id', 'user_id');
}
}

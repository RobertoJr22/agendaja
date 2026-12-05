<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Notifications\Auth\ResetPassword;
use App\Notifications\Auth\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'account_type',
        'phone',
    ];

    /** Por defeito, uma conta é Empresa (as contas antigas eram todas de donos). */
    protected $attributes = [
        'account_type' => 'business',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'account_type' => AccountType::class,
        ];
    }

    /** Confirmação do email em português, pela fila. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail);
    }

    /** Recuperação da palavra-passe em português, pela fila. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword($token));
    }

    public function isClient(): bool
    {
        return $this->account_type === AccountType::Client;
    }

    public function isBusiness(): bool
    {
        return $this->account_type === AccountType::Business;
    }

    /** Página inicial de cada tipo de conta. */
    public function homeRoute(): string
    {
        return $this->isClient() ? 'client.home' : 'dashboard';
    }

    /** Marcações feitas (ou recuperadas) com esta conta Cliente. */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** Moradas guardadas (serviços ao domicílio), da mais recente para a mais antiga. */
    public function addresses(): HasMany
    {
        return $this->hasMany(ClientAddress::class)->latest('id');
    }

    public function business(): HasOne
    {
        return $this->hasOne(Business::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}

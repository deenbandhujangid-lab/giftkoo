<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * One login table for all three roles: super_admin, company, employee.
 */
class User extends Authenticatable
{
    protected $guarded = [];

    protected $hidden = ['password_hash'];

    public $timestamps = false;

    /** Laravel's login system reads the password from this column. */
    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    /** This table has no remember-me column, so Laravel must not try to save one. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /** False when the user (or the user's company) was deactivated by the super admin. */
    public function canLogin(): bool
    {
        return $this->status === 'active' && ($this->role !== 'company' || $this->company?->status === 'active');
    }

    /** The user details the browser is allowed to see. */
    public function publicData(): array
    {
        return [
            'id' => $this->id, 'role' => $this->role, 'name' => $this->name, 'email' => $this->email, 'mobile' => $this->mobile,
            'company_id' => $this->company_id, 'company_name' => $this->company?->name,
        ];
    }
}

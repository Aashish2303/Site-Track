<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $table = 'users';

    protected $primaryKey = 'user_id';

    public $timestamps = false;

    protected $fillable = ['user_role','user_name','user_lname','user_email','user_phone','user_password','user_image','user_added_on','user_added_by','user_updated_on','user_updated_by','user_status'];

    protected $hidden = ['user_password', 'user_vpassword', 'remember_token'];

    protected $casts = ['company_id'=>'integer', 'is_platform_admin'=>'boolean'];

    public function isCompanyAdmin(): bool
    {
        if (!app(\App\Tenancy\CompanyContext::class)->ready()) { return (int)$this->user_role===1; }
        return (bool) $this->role?->is_company_admin;
    }

    public function scopeSiteRole($query, string $key)
    {
        if (!app(\App\Tenancy\CompanyContext::class)->ready()) {
            return $query->where('user_role', $key==='engineer' ? 3 : 7);
        }
        return $query->whereIn('user_role', Role::where('role_key',$key)->where('role_status',1)->select('role_id'));
    }

    protected $attributes = ['user_vpassword' => ''];

    public function getAuthPassword()
    {
        return $this->user_password;
    }

    public function getEmailForPasswordReset()
    {
        return $this->user_email;
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'user_role', 'role_id');
    }
}

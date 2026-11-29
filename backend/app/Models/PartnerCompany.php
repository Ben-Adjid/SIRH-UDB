<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerCompany extends Model
{
    protected $fillable = ['name', 'sector', 'address', 'contact_name', 'contact_email', 'contact_phone', 'status'];

    public function offers(): HasMany
    {
        return $this->hasMany(InternshipOffer::class, 'company_id');
    }
}

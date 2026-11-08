<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessVerification extends Model
{
    protected $guarded = ['id'];

    public function getBusinessBannerAttribute($file)
    {
        if (filter_var($file, FILTER_VALIDATE_URL)) {
            return $file;
        }
        return asset('uploads/verification/' . $file);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

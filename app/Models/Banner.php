<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    protected $guarded = ['id'];
    public function getImageAttribute($image)
    {
        if (filter_var($image, FILTER_VALIDATE_URL)) {
            return $image;
        }
        return asset('uploads/banner/' . $image);
    }
    public function getIsActiveAttribute($value)
    {
        return (bool) $value;
    }

}

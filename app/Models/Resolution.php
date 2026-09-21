<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Resolution extends Model
{
    protected $guarded = [];

    protected $casts = ['fecha_desde' => 'date:Y-m-d', 'fecha_hasta' => 'date:Y-m-d'];

    public function documents()
    {
        return $this->hasMany(Document::class);
    }
}

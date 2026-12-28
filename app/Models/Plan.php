<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = ['code', 'name', 'room_limit'];

    protected $casts = ['room_limit' => 'integer'];

    public static function free(): self
    {
        return static::where('code', 'free')->firstOrFail();
    }
}

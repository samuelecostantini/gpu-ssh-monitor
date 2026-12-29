<?php

namespace App\Models;

use Database\Factories\CustomCommandFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomCommand extends Model
{
    /** @use HasFactory<CustomCommandFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'command',
    ];
}

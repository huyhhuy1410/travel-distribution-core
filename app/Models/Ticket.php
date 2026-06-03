<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
class Ticket extends Model
{
    //
use HasFactory;
    protected $fillable = [
        'title',
        'description',
        'original_price',
        'agent_price',
        'collaborator_price',
        'stock',
    ];
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'reference_id');
    }
}

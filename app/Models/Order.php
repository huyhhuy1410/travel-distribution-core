<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    //
    protected $fillable = [
        'user_id',
        'ticket_id',
        'quantity',
        'total_amount',
        'status',
        'expires_at',
        'seat_number',
    ];
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'reference_id');
    }
 
}

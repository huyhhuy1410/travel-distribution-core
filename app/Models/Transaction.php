<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    //
    protected $fillable = [
      'wallet_id',
      'amount',
      'type',
      'reference_id',
      'description'
    ];
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'reference_id');
    }
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}

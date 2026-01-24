<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    const TYPE_IN = 'in';
    const TYPE_OUT = 'out';

    protected $fillable = [
        'store_id',
        'product_id',
        'type',
        'quantity',
        'note',
        'reference_type',
        'reference_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    /**
     * Get the store that owns the transaction.
     */
    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the product that owns the transaction.
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Scope a query to only include incoming transactions.
     */
    public function scopeIncoming($query)
    {
        return $query->where('type', self::TYPE_IN);
    }

    /**
     * Scope a query to only include outgoing transactions.
     */
    public function scopeOutgoing($query)
    {
        return $query->where('type', self::TYPE_OUT);
    }

    /**
     * Get the reference model (polymorphic).
     */
    public function reference()
    {
        return $this->morphTo();
    }
}

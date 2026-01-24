<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'name',
        'sku',
        'sku_ref',
        'variant',
        'price_selling',
        'price_cost',
        'quantity',
        'store_id',
    ];

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Check if product has sufficient stock
     */
    public function hasSufficientStock($quantity)
    {
        return $this->quantity >= $quantity;
    }

    /**
     * Decrement stock quantity
     */
    public function decrementStock($quantity)
    {
        if (!$this->hasSufficientStock($quantity)) {
            throw new \Exception("Insufficient stock for product: {$this->name}");
        }
        
        return $this->decrement('quantity', $quantity);
    }

    /**
     * Increment stock quantity
     */
    public function incrementStock($quantity)
    {
        return $this->increment('quantity', $quantity);
    }
}

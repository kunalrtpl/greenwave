<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * One movement of packing material — a credit when bags come in, a debit
 * when they go out. Written only by App\Services\PackingStockService, so
 * packing_types.stock and this book can never drift apart.
 */
class PackingStockLedger extends Model
{
    const ENTRY_CREDIT = 'credit';
    const ENTRY_DEBIT  = 'debit';

    protected $table = 'packing_stock_ledgers';

    protected $fillable = [
        'packing_type_id', 'entry_type', 'qty', 'stock_before', 'stock_after',
        'source', 'source_label', 'reference_type', 'reference_id', 'reference_no',
        'remarks', 'notes', 'created_by', 'created_by_name',
    ];

    protected $casts = [
        'qty'          => 'integer',
        'stock_before' => 'integer',
        'stock_after'  => 'integer',
    ];

    public function packingType()
    {
        return $this->belongsTo('App\PackingType', 'packing_type_id', 'id');
    }

    public function addedby()
    {
        return $this->belongsTo('App\User', 'created_by', 'id');
    }

    public function scopeForType($query, $packingTypeId)
    {
        return $query->where('packing_type_id', $packingTypeId);
    }

    public function getIsCreditAttribute()
    {
        return $this->entry_type === self::ENTRY_CREDIT;
    }

    /** Positive when stock came in, negative when it went out. */
    public function getSignedQtyAttribute()
    {
        return $this->is_credit ? $this->qty : -$this->qty;
    }
}

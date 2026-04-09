<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientQuotation extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_id',
        'inquiry_id',           // Added: Links this quote to the specific ECO chat
        'quotation_number',
        'rfq_reference',
        'issue_date',
        'valid_until',
        'delivery_date',        // Added: Client requested delivery date
        'status',
        'prepared_by',
        'manufacturer_info',
        'billing_address',
        'shipping_address',
        'lead_time',
        'incoterms',
        'shipping_method',
        'payment_terms',
        'payment_mode',         // Added: Cash, Bank Transfer, Check
        'subtotal',
        'shipping_cost',
        'tax',
        'grand_total',
        'currency',
        'terms_conditions',
        'custom_notes',
        'client_accepted_at',
        'client_rejected_at',
        'reject_reason',        // Added: Why the client rejected it
        'request_new_quote',    // Added: If they want a revision
        'expired_at',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'valid_until' => 'date',
        'delivery_date' => 'date',             // Ensures it is treated as a Carbon date object
        'client_accepted_at' => 'datetime',
        'client_rejected_at' => 'datetime',
        'expired_at' => 'datetime',
        'request_new_quote' => 'boolean',      // Ensures it is treated as true/false
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    // NEW: Relationship to the ECO Inquiry
    public function inquiry()
    {
        return $this->belongsTo(\App\Models\eco\Inquiry::class);
    }

    public function items()
    {
        return $this->hasMany(ClientQuotationItem::class, 'quotation_id');
    }

    public function preparedBy()
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }
}
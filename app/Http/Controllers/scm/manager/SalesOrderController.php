<?php

namespace App\Http\Controllers\scm\manager;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use Inertia\Inertia;

class SalesOrderController extends Controller
{
    /**
     * Display sales orders that have been approved by ECO and are ready for SCM.
     */
    public function index()
    {
        // FIX: Changed 'queue' to 'orderQueue' in with() and whereHas()
        $orders = PurchaseOrder::with(['client', 'items.product', 'orderQueue'])
            ->whereHas('orderQueue', function ($q) {
                // Adjusting stage name if you changed it in the Push controller logic
                $q->where('stage', 'scm_received')->orWhere('stage', 'scm');
            })
            ->orderBy('created_at', 'asc')
            ->get();

        return Inertia::render('Dashboard/SCM/Manager/sales-order', [
            'orders' => $orders,
        ]);
    }

    /**
     * Forward a sales order to the Inventory module for material availability check.
     */
    public function forwardToINV(PurchaseOrder $order)
    {
        // FIX: Changed 'queue' to 'orderQueue'
        $order->load('orderQueue');
        $queue = $order->orderQueue;

        // Note: Check if you are using 'scm' or 'scm_received' in your Push logic
        if (! $queue || ($queue->stage !== 'scm_received' && $queue->stage !== 'scm')) {
            return redirect()->back()->withErrors(['error' => 'Order not in correct stage for forwarding to Inventory.']);
        }

        $queue->update([
            'stage' => 'inv_check',
            'inv_checked_at' => now(),
            'notes' => ($queue->notes ? $queue->notes."\n" : '').'Forwarded to INV on '.now(),
        ]);

        return redirect()->back()->with('success', 'Order forwarded to Inventory for material check.');
    }
}
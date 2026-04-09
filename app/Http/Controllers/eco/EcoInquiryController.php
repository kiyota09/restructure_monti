<?php

namespace App\Http\Controllers\eco;

use App\Http\Controllers\Controller;
use App\Models\eco\Inquiry;
use App\Models\eco\ConversationMessage;
use App\Models\eco\ConversationAttachment;
use App\Models\EcoQuotation; 
use App\Models\EcoQuotationItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class EcoInquiryController extends Controller
{
    /**
     * Display a listing of the inquiries.
     */
    public function index()
    {
        $inquiries = Inquiry::with(['client', 'product'])->latest()->get();
        return Inertia::render('Dashboard/ECO/Inquiry', ['inquiries' => $inquiries]);
    }

    /**
     * Display the specific inquiry and conversation page.
     */
    public function show($id)
    {
        $inquiry = Inquiry::with(['client', 'product', 'messages' => function ($query) {
            // Eager load attachments so they appear in the chat bubbles
            $query->with('attachments')->oldest();
        }])->findOrFail($id);

        $quotations = EcoQuotation::with('items')
            ->where('inquiry_id', $inquiry->id)
            ->latest()
            ->get();

        return Inertia::render('Dashboard/ECO/InquiryShow', [
            'inquiry' => $inquiry,
            'quotations' => $quotations,
            'allProducts' => \App\Models\inv\Product::select('id', 'name')->get(),
        ]);
    }

    /**
     * Handle the "Issue Quotation" form submission.
     */
    public function issueQuotation(Request $request, Inquiry $inquiry)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.fabric' => 'required|string',
            'items.*.design' => 'nullable|string',
            'items.*.color' => 'required|string',
            'items.*.kilos' => 'required|numeric|min:0.01',
            'items.*.price' => 'required|numeric|min:0',
            'delivery_date' => 'required|date',
            'payment_terms' => 'required|string',
            'notes' => 'nullable|string',
        ]);

        $grandTotal = collect($validated['items'])->sum('price');

        DB::beginTransaction();
        try {
            // 1. Create the EcoQuotation
            $quotation = EcoQuotation::create([
                'client_id'      => $inquiry->client_id,
                'inquiry_id'     => $inquiry->id,
                'quotation_number' => 'ECO-QT-' . date('Y') . '-' . strtoupper(Str::random(5)),
                'delivery_date'  => $validated['delivery_date'],
                'payment_terms'  => $validated['payment_terms'],
                'notes'          => $validated['notes'],
                'grand_total'    => $grandTotal,
                'status'         => 'sent',
            ]);

            // 2. Save the fabric items
            foreach ($validated['items'] as $item) {
                $productId = ($item['fabric'] === $inquiry->product?->name) ? $inquiry->product_id : null;

                $quotation->items()->create([
                    'product_id' => $productId,
                    'fabric'     => $item['fabric'],
                    'design'     => $item['design'] ?? null,
                    'color'      => $item['color'],
                    'kilos'      => $item['kilos'],
                    'price'      => $item['price'],
                ]);
            }

            // 3. Create System Message for the chat
            ConversationMessage::create([
                'inquiry_id' => $inquiry->id,
                'sender_type' => 'eco',
                'message' => "Quotation Issued: {$quotation->quotation_number}\nTotal: ₱" . number_format($grandTotal, 2) . "\nTerms: " . $validated['payment_terms'],
                'is_system_event' => true,
            ]);

            // 4. Update Inquiry Status
            $inquiry->update([
                'status' => 'quotation_sent',
                'last_message_at' => now()
            ]);

            DB::commit();
            return back()->with('success', 'Quotation sent successfully!');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Quotation Error: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Database Error: ' . $e->getMessage()]);
        }
    }

    /**
     * Handle sending a standard chat message with multiple files.
     */
    public function sendMessage(Request $request, Inquiry $inquiry)
    {
        $request->validate([
            'message' => 'required_without:files|nullable|string|max:2000',
            'files.*' => 'nullable|file|max:10240', // 10MB per file
        ]);

        // 1. Create the Message
        $message = ConversationMessage::create([
            'inquiry_id' => $inquiry->id,
            'sender_type' => 'eco',
            'message' => $request->message ?? '',
        ]);

        // 2. Process Multiple Files (Attachments)
        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = $file->store('eco_attachments', 'public');
                
                ConversationAttachment::create([
                    'conversation_message_id' => $message->id,
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'file_type' => $file->getMimeType(),
                ]);
            }
        }

        $inquiry->update(['last_message_at' => now()]);

        return back();
    }
}
<?php
namespace App\Repositories;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemExtra;
use App\Models\Payment;
use App\Models\Customer;
use App\Models\RestaurantTable;
use App\Services\Orders\OrderStatus;
use App\Services\WhatsAppService;
use DB;

class OrderRepository extends BaseRepository
{
    public function __construct(Order $model, private \App\Services\Orders\OrderPricer $pricer, private \App\Services\Orders\OrderStock $stock)
    {
        parent::__construct($model);
    }

    public function getAll()
    {
        return $this->paginate(15, ["*"], ["customer"]);
    }
    public function find(int $id, array $relations = []): ?\Illuminate\Database\Eloquent\Model
    {
        return parent::find($id, [
            "customer" => fn($q) => $q->withTrashed(),
            "items.item" => fn($q) => $q->withTrashed(),
            "items.variant",
            "items.extras.extra",
            "payments"
        ]);
    }

    public function createOrder($data)
    {
        \Illuminate\Support\Facades\Log::info("OrderRepo: Creating order for customer phone: " . ($data["customer_phone"] ?? 'N/A'));
        $sequence = app(\App\Services\Orders\OrderSequence::class);
        $idempotencyKey = $data["idempotency_key"] ?? null;
        $fingerprint = $idempotencyKey ? \App\Services\Orders\IdempotencyKey::fingerprint($data) : null;

        app(\App\Services\Orders\OrderWorkflow::class)->expireUnpaid(); // frees their stock for this order

        DB::beginTransaction();
        try {
            // First statement of the transaction: locks today's sequence row, so order
            // numbers, tokens and stock checks of simultaneous orders do not collide.
            $orderNum = $sequence->nextOrderNumber();

            // Same submit sent again (double click, retry after a lost response):
            // hand back the order already made instead of creating a second one.
            if ($idempotencyKey) {
                $existing = Order::withTrashed()->where("idempotency_key", $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    DB::rollBack();
                    if ($existing->idempotency_hash !== $fingerprint) {
                        throw new \App\Services\Orders\IdempotencyConflict($existing);
                    }
                    \Illuminate\Support\Facades\Log::info("OrderRepo: duplicate submit, returning existing order " . $existing->order_number);
                    $existing->idempotentReplay = true;

                    return $existing;
                }
            }

            $fromStaff = ($data["source"] ?? "Online") === "POS";
            $quote = $this->pricer->quote($data["items"] ?? [], ! $fromStaff, $data["coupon_id"] ?? null);
            if (isset($data["grand_total"]) && ! $quote->matches($data["grand_total"])) {
                throw new \App\Services\Orders\PriceChanged($quote);
            }

            $customerId = $data["customer_id"] ?? null;
            if (!$customerId && !empty($data["customer_phone"])) {
                // A known customer keeps their name: anyone can type a phone number
                $customer = Customer::firstOrCreate(
                    ["phone" => $data["customer_phone"]],
                    ["name" => !empty($data["customer_name"]) ? $data["customer_name"] : "Guest Customer"]
                );
                $customerId = $customer->id;
                \Illuminate\Support\Facades\Log::info("OrderRepo: Customer created/found ID: " . $customerId);
            }

            $isOnline = in_array($data["payment_method"], ["PayU", "UPI", "Online"]);
            
            // Reusable tokens: lowest free one from the cafe's starting token
            $startToken = (int) ((app()->bound('tenant') ? app('tenant')->starting_token : 100) ?: 100);
            $tokenNumber = $sequence->nextToken($startToken);

            $table = $this->tableFor($data);

            $order = Order::create([
                "order_number" => $orderNum,
                "idempotency_key" => $idempotencyKey,
                "idempotency_hash" => $fingerprint,
                "token_number" => $tokenNumber,
                "customer_id" => $customerId,
                "coupon_id" => $quote->coupon?->id,
                "order_type" => $data["order_type"],
                "source" => $data["source"] ?? "Online",
                "table_id" => $table?->id,
                "table_number" => $data["order_type"] === "Dine-in" ? ($table?->name ?? $data["table_number"] ?? null) : null,
                "delivery_address" => $data["delivery_address"] ?? null,
                "note" => $data["note"] ?? null,
                "total_amount" => $quote->subtotal,
                "discount_amount" => $quote->discount,
                "tax_amount" => $quote->tax,
                "tax_included" => $quote->taxIncluded(),
                "grand_total" => $quote->total(),
                "payment_method" => $data["payment_method"],
                "payment_status" => $data["payment_status"] ?? ($quote->total() > 0 && $data["payment_method"] != "Pending" && !$isOnline ? "Paid" : "Pending"),
                // Staff orders go straight to the kitchen; online orders wait to be accepted
                "status" => $fromStaff ? OrderStatus::PREPARING : ($isOnline ? OrderStatus::PENDING_PAYMENT : OrderStatus::PENDING),
            ]);
            \Illuminate\Support\Facades\Log::info("OrderRepo: Order record created ID: " . $order->id . " Num: " . $orderNum);

            // The guests are here: the reservation has done its job
            if ($table?->is_reserved) {
                $table->update(["reserved_at" => null, "reserved_for" => null]);
            }

            foreach ($quote->lines as $line) {
                $item = $line["item"];
                $oi = OrderItem::create([
                    "item_name" => $item->name,
                    "variant_name" => $line["variant"]?->name,
                    "default_size" => $item->default_size,
                    "order_id" => $order->id,
                    "item_id" => $item->id,
                    "item_variant_id" => $line["variant"]?->id,
                    "price" => $line["price"],
                    "quantity" => $line["quantity"],
                    "total" => $line["total"],
                    "gst_rate" => $line["gst_rate"],
                    "station" => $item->station ?: "kitchen", // as made at the time of the order
                ]);

                foreach ($line["add_ons"] as $addOn) {
                    OrderItemExtra::create([
                        "order_item_id" => $oi->id,
                        $addOn instanceof \App\Models\ModifierOption ? "modifier_option_id" : "item_extra_id" => $addOn->id,
                        "name" => $addOn->name,
                        "price" => $addOn->price
                    ]);
                }
            }

            $this->stock->take($order); // items and the ingredients of their recipes
            \App\Models\OrderEvent::log($order, "placed", null, $order->status, $fromStaff ? "At the counter" : "Online menu", $fromStaff ? null : "Customer");

            Payment::create([
                "order_id" => $order->id,
                "method" => $data["payment_method"],
                "amount" => $order->grand_total,
                "date" => date("Y-m-d"),
                "status" => $order->payment_status
            ]);
            \Illuminate\Support\Facades\Log::info("OrderRepo: Payment record created for Order ID: " . $order->id);

            if ($customerId) {
                $customer = Customer::find($customerId);
                if ($customer) {
                    $customer->increment("total_orders");
                    $customer->increment("total_spending", $order->grand_total);

                    if (!empty($data["save_address"]) && !empty($data["street_address"])) {
                        \App\Models\CustomerAddress::updateOrCreate(
                            [
                                'customer_id' => $customer->id,
                                'street_address' => $data["street_address"],
                                'city' => $data["city"] ?? '',
                                'pincode' => $data["pincode"] ?? ''
                            ],
                            [
                                'state' => $data["state"] ?? '',
                                'label' => $data["address_label"] ?? 'Home',
                                'is_default' => $customer->addresses->count() == 0 // First address is default
                            ]
                        );
                    }
                }
            }

            DB::commit();
            \Illuminate\Support\Facades\Log::info("OrderRepo: Transaction committed successfully for Order: " . $orderNum);

            // Send Status Email immediately for Home Delivery (Order Received)
            if ($order->order_type == 'Home Delivery') {
                $this->sendOrderStatusEmail($order);
            }

            // Send Invoice ONLY if Payment is already Paid (CASH/POS)
            if ($order->payment_status == 'Paid') {
                $this->sendInvoiceEmail($order);
                $this->sendOrderWhatsAppNotification($order);
            }

            return $order;
        } catch (\App\Services\Orders\IdempotencyConflict $e) {
            throw $e; // already rolled back
        } catch (\App\Services\Orders\PriceChanged $e) {
            DB::rollBack(); // nothing ordered; not an error worth logging as one
            throw $e;
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            \Illuminate\Support\Facades\Log::error("OrderRepo Exception: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * The table of a dine-in order: from the QR code the guest scanned, or the
     * number typed at the counter. A "table_id" sent by the client is ignored.
     */
    private function tableFor(array $data): ?RestaurantTable
    {
        if ($data["order_type"] !== "Dine-in") {
            return null;
        }
        if (!empty($data["table_token"])) {
            $table = is_string($data["table_token"]) ? RestaurantTable::findByToken($data["table_token"]) : null;

            return $table ?? throw new \Exception("This table's QR code is no longer valid. Please scan the code on your table again, or ask our staff.");
        }

        return RestaurantTable::findByName($data["table_number"] ?? null);
    }

    public function sendInvoiceEmail($order)
    {
        try {
            // Ensure customer info is loaded
            if (!$order->relationLoaded('customer')) {
                $order->load(['customer' => fn($q) => $q->withTrashed()]);
            }

            if ($order->customer && !empty($order->customer->email)) {
                // Now load full items details for the actual mail body
                $fullOrder = $this->find($order->id);
                \Illuminate\Support\Facades\Mail::to($order->customer->email)->send(new \App\Mail\OrderInvoiceMail($fullOrder));
                \Illuminate\Support\Facades\Log::info("OrderRepo: Invoice email sent to " . $order->customer->email . " for Order #" . $order->order_number);
                \App\Models\EmailLog::log($order->customer->email, 'Order Invoice #' . $order->order_number, 'sent');
                return true;
            } else {
                \Illuminate\Support\Facades\Log::info("OrderRepo: No email address found for customer in Order #" . $order->order_number . ". Skipping email.");
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("OrderRepo Mail Error for Order #" . $order->order_number . ": " . $e->getMessage());
            if ($order->customer && !empty($order->customer->email)) {
                \App\Models\EmailLog::log($order->customer->email, 'Order Invoice #' . $order->order_number, 'failed', $e->getMessage());
            }
        }
        return false;
    }

    public function sendOrderStatusEmail($order)
    {
        try {
            if (!$order->relationLoaded('customer')) {
                $order->load(['customer' => fn($q) => $q->withTrashed()]);
            }

            if ($order->customer && !empty($order->customer->email)) {
                $order->load('items.item');
                \Illuminate\Support\Facades\Mail::to($order->customer->email)->send(new \App\Mail\OrderStatusMail($order));
                \Illuminate\Support\Facades\Log::info("OrderRepo: Status email sent to " . $order->customer->email . " for Order #" . $order->order_number);
                \App\Models\EmailLog::log($order->customer->email, 'Order Status #' . $order->order_number, 'sent');
                return true;
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("OrderRepo Status Mail Error: " . $e->getMessage());
            if ($order->customer && !empty($order->customer->email)) {
                \App\Models\EmailLog::log($order->customer->email, 'Order Status #' . $order->order_number, 'failed', $e->getMessage());
            }
        }
        return false;
    }

    public function sendOrderWhatsAppNotification($order)
    {
        try {
            if (!$order->relationLoaded('customer')) {
                $order->load(['customer' => fn($q) => $q->withTrashed()]);
            }

            if ($order->customer && !empty($order->customer->phone)) {
                $whatsapp = app(WhatsAppService::class);
                $template = config('services.whatsapp.order_paid_template');
                
                // Example Parameters: [Customer Name, Order Number, Status, Amount]
                $params = [
                    $order->customer->name ?? 'Customer',
                    $order->order_number,
                    $order->status,
                    number_format($order->grand_total, 2)
                ];

                $whatsapp->sendTemplateMessage($order->customer->phone, $template, $params);
                \Illuminate\Support\Facades\Log::info("OrderRepo: WhatsApp notification sent to " . $order->customer->phone . " for Order #" . $order->order_number);
                return true;
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("OrderRepo WhatsApp Error: " . $e->getMessage());
        }
        return false;
    }
}

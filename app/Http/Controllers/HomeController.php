<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use App\Models\Category;
use App\Models\Item;
use App\Repositories\OrderRepository;
use App\Http\Requests\PlaceOrderRequest;

class HomeController extends Controller {
    public function index() {
        // Platform hosts have no storefront: posapp.* goes to signup, admin.* to the panel
        $context = app()->bound('tenancy.context') ? app('tenancy.context') : null;
        if ($context === \App\Tenancy\HostResolver::CENTRAL) {
            return redirect()->route('central.signup');
        }
        if ($context === \App\Tenancy\HostResolver::ADMIN) {
            return redirect('/cp/dashboard');
        }

        $tenant = app()->bound('tenant') ? app('tenant') : \App\Models\Tenant::first();
        if ($tenant && $tenant->disable_home_page) {
            return redirect('/cp/dashboard');
        }

        $categories = Category::onMenu()->ordered()->get();
        $items = Item::withSellableOptions()->with("images")->onMenu()->where("stock_quantity", ">", 0)->ordered()->get();
        $coupons = \App\Models\Coupon::where('show_on_home', 1)->where('coupon_type', '!=', 'Internal')->get();
        
        $customer = \App\Models\Customer::with('addresses')->find(session('customer_id'));
        $recentItems = collect();
        if($customer) {
            $orderIds = \App\Models\Order::where('customer_id', $customer->id)->pluck('id');
            $recentItemIds = \App\Models\OrderItem::whereIn('order_id', $orderIds)
                ->distinct()
                ->pluck('item_id');
            
            $recentItems = Item::withSellableOptions()
                ->whereIn('id', $recentItemIds)
                ->onMenu()
                ->where('stock_quantity', '>', 0)
                ->limit(10)
                ->get();
        }

        $activeGateways = \App\Models\PaymentGateway::where('tenant_id', $tenant->id)->where('is_active', 1)->pluck('gateway_name')->toArray();
        // Opened through the QR code on a table
        $qrTable = $tenant->dine_in_enabled ? app(\App\Services\Tables\TableSession::class)->table() : null;

        return view("welcome", compact("categories", "items", "coupons", "customer", "recentItems", "activeGateways", "qrTable"));
        
    }

    public function placeOrder(PlaceOrderRequest $request, OrderRepository $repo) {
        try {
            $tenant = app()->bound('tenant') ? app('tenant') : \App\Models\Tenant::first();
            if ($tenant && $tenant->disable_home_page) {
                return response()->json(['status' => false, 'message' => 'Storefront ordering is currently disabled. Please contact the administrator.']);
            }
            
            $data = $request->validated();
            $data["source"] = "Online"; // the menu's hours and prices apply, and it waits for an online payment
            $data["payment_status"] = "Pending";
            $data["customer_id"] = session("customer_id");
            if (! $data["customer_id"]) {
                unset($data["save_address"]); // a typed phone number must not change that customer's address book
            }
            $data["idempotency_key"] = \App\Services\Orders\IdempotencyKey::from($request);
            
            \Illuminate\Support\Facades\Log::info("PlaceOrder: Creating order with method: " . $data["payment_method"]);
            $order = $repo->createOrder($data);
            \Illuminate\Support\Facades\Log::info("PlaceOrder: Order created successfully. Order #: " . $order->order_number);
            
            if ($order->payment_method == 'UPI' || $order->payment_method == 'PayU' || $order->payment_method == 'Online') {
                $tenant = app()->bound('tenant') ? app('tenant') : null;
                
                // If direct UPI is selected and we have a VPA (upi_id)
                if ($order->payment_method == 'UPI' && $tenant && $tenant->upi_id) {
                    $upi_vpa = $tenant->upi_id;
                    $shop_name = $tenant->name ?? 'Shop';
                    $order_msg = "Order #" . $order->order_number;
                    
                    // Standard UPI Deep Link: upi://pay?pa=VPA&pn=NAME&am=AMOUNT&cu=INR&tn=MESSAGE
                    $upi_url = "upi://pay?pa=" . $upi_vpa . "&pn=" . urlencode($shop_name) . "&am=" . $order->grand_total . "&cu=INR&tn=" . urlencode($order_msg);
                    
                    \Illuminate\Support\Facades\Log::info("PlaceOrder: Redirecting to UPI App: " . $upi_url);
                    return response()->json([
                        'status' => true,
                        'is_upi' => true,
                        'order_number' => $order->order_number,
                        'redirect_url' => $upi_url,
                        'data' => $order,
                        'message' => 'Opening UPI Apps...'
                    ]);
                }

                // Fallback to PayU for ONLINE or if UPI ID is missing
                $redirectUrl = route('payu.pay', ['order_number' => $order->order_number, 'payment_method' => $order->payment_method]);
                \Illuminate\Support\Facades\Log::info("PlaceOrder: Redirecting to PayU: " . $redirectUrl);
                return response()->json([
                    'status' => true,
                    'is_upi' => true, // Trigger polling modal for all online payments
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'redirect_url' => $redirectUrl,
                    'data' => $order,
                    'message' => 'Redirecting to payment gateway...'
                ]);
            }

            \Illuminate\Support\Facades\Log::info("PlaceOrder: Order completed for Cash/Offline.");
            return response()->json([
                'status' => true,
                'order_number' => $order->order_number,
                'data' => $order,
                'message' => 'Order placed successfully!'
            ]);
        } catch (\App\Services\Orders\PriceChanged $e) {
            return $e->response();
        } catch (\App\Services\Orders\IdempotencyConflict $e) {
            return $this->sendError($e->getMessage(), 409);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->sendError($e->getMessage(), 422);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("PlaceOrder Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return $this->sendError($e->getMessage(), 422);
        }
    }

    public function orderSuccess($order_number) {
        $order = \App\Models\Order::with('items')->where('order_number', $order_number)->firstOrFail();
        return view('order-success', compact('order'));
    }

    public function checkStatus($order_number) {
        $order = \App\Models\Order::where('order_number', $order_number)->first();
        if(!$order) return response()->json(['status' => false]);
        return response()->json([
            'status' => true,
            'payment_status' => $order->payment_status,
            'order_status' => $order->status
        ]);
    }
}

@php
    use App\Services\Orders\OrderStatus;

    $cafeName = $tenant_info->name ?? config('app.name');
    $closed = in_array($order->status, OrderStatus::CLOSED, true);
    $paid = $order->payment_status === 'Paid';
    $toPayOnline = ! $closed && $order->payment_status === 'Pending' && in_array($order->payment_method, ['UPI', 'PayU', 'Online'], true) && $order->source === 'Online';
    $upiId = $toPayOnline && $order->payment_method === 'UPI' ? ($tenant_info->upi_id ?? null) : null; // straight to the cafe
    [$headline, $subline, $icon, $headColor] = match (true) {
        $order->status === OrderStatus::CANCELLED => ['Order Cancelled', $order->payment_status === 'Refunded' ? 'Your money will be refunded.' : 'This order will not be prepared.', 'fa-times-circle', '#747d8c'],
        $order->status === OrderStatus::PAYMENT_FAILED => ['Payment Not Received', 'Pay now, or order again.', 'fa-exclamation-circle', '#e67e22'],
        $toPayOnline => ['Complete Payment', $upiId ? 'Click below to pay via any UPI app.' : 'Your order starts after the payment.', 'fa-wallet', '#3498db'],
        $order->status === OrderStatus::ACCEPTED => ['Order Accepted!', 'The kitchen will start soon.', 'fa-check-circle', '#10ac84'],
        $order->status === OrderStatus::PREPARING => ['Being Prepared', 'The kitchen is working on your order.', 'fa-fire', '#e67e22'],
        $order->status === OrderStatus::READY => ['Order Ready!', $order->order_type === 'Takeaway' ? 'Please collect it at the counter.' : 'It will be with you in a moment.', 'fa-bell', '#10ac84'],
        $order->status === OrderStatus::SERVED => [$order->order_type === 'Home Delivery' ? 'On Its Way!' : 'Enjoy!', $paid ? 'Thank you for your order.' : 'Please pay at the counter or to our staff.', 'fa-utensils', '#10ac84'],
        $order->status === OrderStatus::COMPLETED => ['Thank You!', 'Your order is complete.', 'fa-check-circle', '#10ac84'],
        default => ['Order Received!', 'Waiting for the cafe to accept it.', 'fa-check-circle', '#10ac84'],
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $headline }} | {{ $cafeName }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&display=swap" rel="stylesheet">
    <style>
        :root { --primary: #ff4757; --dark: #2f3542; --light: #f1f2f6; }
        body { font-family: "Outfit", sans-serif; background-color: #f8f9fa; color: var(--dark); padding: 50px 15px; }
        .success-box { background: white; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); max-width: 500px; margin: 0 auto; overflow: hidden; }
        .success-header { background: #10ac84; color: white; padding: 40px 20px; text-align: center; }
        .check-icon { font-size: 60px; margin-bottom: 15px; animation: scaleIn 0.5s ease; }
        @keyframes scaleIn { 0% { transform: scale(0); } 100% { transform: scale(1); } }
        .dashed-line { border-top: 2px dashed #eee; margin: 20px 0; }
        .item-list { font-size: 14px; margin-bottom: 15px; border-bottom: 1px solid #f1f2f6; padding-bottom: 10px; }
        .item-list:last-child { border-bottom: none; }
        .qty-btn { width: 32px; height: 32px; border-radius: 50%; border: 1px solid #dfe4ea; background: white; font-weight: 800; line-height: 1; }
        .qty-btn:disabled { opacity: .4; }
        .line-removed { opacity: .45; text-decoration: line-through; }
        @media print {
            body { background: white !important; padding: 0 !important; }
            .btn, a, .action-btns, .no-print { display: none !important; }
            .success-box { box-shadow: none !important; max-width: 100% !important; border-radius: 0 !important; margin: 0 !important; }
        }
    </style>
</head>
<body>

    <div class="success-box">
        <div class="success-header" style="background: {{ $headColor }};">
            <i class="fas {{ $icon }} check-icon"></i>
            <h2 class="fw-bold mb-1">{{ $headline }}</h2>
            <p class="mb-0 opacity-75">{{ $subline }}</p>
            @if($order->token_number && ! $closed && ! $toPayOnline)
                <div class="mt-2 fw-bold">Token #{{ $order->token_number }}</div>
            @endif
        </div>
        
        <div class="p-4">
            <h5 class="fw-bold text-center mb-4">Order #{{ $order->order_number }}</h5>
            
            <div class="d-flex justify-content-between mb-2 small">
                <span class="text-muted">Customer</span>
                <span class="text-dark fw-bold">{{ $order->customer->name ?? 'Guest' }}</span>
            </div>
            <div class="d-flex justify-content-between mb-2 small">
                <span class="text-muted">Phone</span>
                <span class="text-dark fw-bold">{{ $order->customer ? str_repeat('*', max(0, strlen($order->customer->phone) - 4)) . substr($order->customer->phone, -4) : 'N/A' }}</span>
            </div>
            <div class="d-flex justify-content-between mb-2 small">
                <span class="text-muted">Type</span>
                <span class="text-dark fw-bold text-end">
                    {{ $order->order_type }}
                    @if($order->table_number) <span class="badge bg-danger ms-1">Table {{ $order->table_number }}</span> @endif
                    @if($order->order_type == "Home Delivery" && $order->delivery_address)
                        <br><span class="text-muted" style="font-size: 11px; font-weight: normal;">{{ $order->delivery_address }}</span>
                    @endif
                </span>
            </div>
            <div class="d-flex justify-content-between mb-2 small">
                <span class="text-muted">Payment</span>
                <span class="text-dark fw-bold">{{ $order->payment_method }} • 
                    <span class="{{ $order->payment_status == 'Paid' ? 'text-success' : 'text-warning' }}">{{ $closed && ! $paid && $order->payment_status === 'Pending' ? 'Not paid' : $order->payment_status }}</span>
                </span>
            </div>

            <div id="orderMessage" class="alert py-2 small text-center d-none no-print" role="status"></div>

            @if($secondsLeft > 0)
            {{-- Only a display: the server decides whether a change is still in time --}}
            <div id="changeBox" class="alert alert-warning text-center py-2 mt-3 mb-0 no-print">
                <div class="small fw-bold mb-2">You can {{ $canEdit ? 'change or cancel' : 'cancel' }} this order for <span id="secondsLeft">{{ $secondsLeft }}</span>s</div>
                <button type="button" id="saveChanges" class="btn btn-sm btn-success rounded-pill px-3 fw-bold d-none">Save Changes</button>
                <button type="button" id="cancelOrder" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-bold">Cancel Order</button>
            </div>
            @endif

            <div class="dashed-line"></div>
            
            @if($toPayOnline && ! $upiId || $order->status === OrderStatus::PAYMENT_FAILED)
                <a href="{{ route('payu.pay', $order->order_number) }}" class="btn btn-primary rounded-pill w-100 py-3 fw-bold mb-4">PAY ₹{{ number_format($order->grand_total, 2) }} NOW</a>
            @endif
            @if($upiId)
            <div class="bg-light p-4 rounded-4 text-center mb-4 border border-primary border-opacity-25 payment-preview-box shadow-sm">
                <h6 class="fw-bold mb-3 text-dark"><i class="fas fa-mobile-alt text-primary me-2"></i>Pay via UPI App</h6>
                
                @php
                    $upiName = rawurlencode($cafeName);
                    $baseUpi = "pa=" . $upiId . "&pn=" . $upiName . "&am=" . $order->grand_total . "&tr=" . $order->order_number . "&cu=INR";
                    $upiUrl = "upi://pay?" . $baseUpi;
                @endphp

                <!-- App Selection Grid (High-Quality Logos) -->
                <div class="row g-2 mb-4">
                    <div class="col-4">
                        <a href="{{ $upiUrl }}" class="btn btn-outline-dark w-100 rounded-3 py-3 px-1 fw-bold border-0 shadow-sm bg-white h-100 d-flex flex-column align-items-center justify-content-center">
                            <img src="https://www.gstatic.com/images/branding/product/1x/gpay_32dp.png" height="24" class="mb-1">
                            <span style="font-size: 10px;">GPay</span>
                        </a>
                    </div>
                    <div class="col-4">
                        <a href="{{ $upiUrl }}" class="btn btn-outline-dark w-100 rounded-3 py-3 px-1 fw-bold border-0 shadow-sm bg-white h-100 d-flex flex-column align-items-center justify-content-center">
                            <img src="https://vggmail.com/logos/phonepe.png" onerror="this.src='https://upload.wikimedia.org/wikipedia/commons/thumb/7/71/PhonePe_Logo.svg/2560px-PhonePe_Logo.svg.png'; this.style.height='12px';" height="24" class="mb-1">
                            <span style="font-size: 10px;">PhonePe</span>
                        </a>
                    </div>
                    <div class="col-4">
                        <a href="{{ $upiUrl }}" class="btn btn-outline-dark w-100 rounded-3 py-3 px-1 fw-bold border-0 shadow-sm bg-white h-100 d-flex flex-column align-items-center justify-content-center">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/2/24/Paytm_Logo_%28standalone%29.svg/2560px-Paytm_Logo_%28standalone%29.svg.png" height="15" class="mb-2 mt-1">
                            <span style="font-size: 10px;">Paytm</span>
                        </a>
                    </div>
                    <div class="col-4">
                        <a href="{{ $upiUrl }}" class="btn btn-outline-dark w-100 rounded-3 py-3 px-1 fw-bold border-0 shadow-sm bg-white h-100 d-flex flex-column align-items-center justify-content-center">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/a/a4/Amazon_Pay_logo.svg/2560px-Amazon_Pay_logo.svg.png" height="15" class="mb-2 mt-1">
                            <span style="font-size: 10px;">Amazon Pay</span>
                        </a>
                    </div>
                    <div class="col-4">
                        <a href="{{ $upiUrl }}" class="btn btn-outline-dark w-100 rounded-3 py-3 px-1 fw-bold border-0 shadow-sm bg-white h-100 d-flex flex-column align-items-center justify-content-center">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/e/e1/UPI-Logo.png/1200px-UPI-Logo.png" height="20" class="mb-1">
                            <span style="font-size: 10px;">BHIM</span>
                        </a>
                    </div>
                    <div class="col-4">
                        <a href="{{ $upiUrl }}" class="btn btn-primary w-100 rounded-3 py-3 px-1 fw-bold border-0 shadow-sm h-100 d-flex flex-column align-items-center justify-content-center text-white">
                            <i class="fas fa-ellipsis-h fa-lg mb-2"></i>
                            <span style="font-size: 10px;">OTHER</span>
                        </a>
                    </div>
                </div>

                <div class="text-muted small mb-4 bg-white p-2 rounded">
                    <strong>₹{{ number_format($order->grand_total, 2) }}</strong> payable to <code>{{ $upiId }}</code>
                </div>

                <div class="d-inline-block bg-white p-2 rounded shadow-sm mb-4" id="qrcode" style="border: 2px solid #f1f2f6;"></div>
                <div class="small fw-bold text-muted d-block mb-3">SCAN ANY QR APP</div>
                
                <div class="dashed-line mb-4"></div>

                <div class="bg-white p-3 rounded-4 border shadow-sm">
                   <div class="small fw-bold text-muted text-uppercase mb-2">Store UPI ID</div>
                   <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded-3 border">
                       <code class="fs-6 text-dark fw-bold" id="upi_id_text">{{ $upiId }}</code>
                       <button class="btn btn-sm btn-primary rounded-pill px-4 fw-bold" onclick="copyUPI()">COPY</button>
                   </div>
                </div>
            </div>
            @endif

            <h6 class="fw-bold mb-3 small text-muted text-uppercase">Items Ordered</h6>
            
            @foreach($order->items as $orderItem)
                <div class="item-list d-flex justify-content-between align-items-start">
                    <div data-line="{{ $orderItem->id }}" data-quantity="{{ $orderItem->quantity }}" data-price="{{ $orderItem->price }}">
                        <div class="fw-bold"><span class="line-quantity">{{ $orderItem->quantity }}</span>x {{ $orderItem->display_name }} {{ ($size = $orderItem->display_variant ?? $orderItem->display_size) ? '- ' . $size : '' }}</div>
                        @if($orderItem->display_variant)
                            <div class="small text-muted mb-1"><i class="fas fa-caret-right me-1"></i>{{ $orderItem->display_variant }}</div>
                        @endif
                        @if($orderItem->extras->count() > 0)
                            <div class="small text-success"><i class="fas fa-plus me-1"></i>
                                @foreach($orderItem->extras as $ext)
                                    {{ $ext->display_name }}@if(!$loop->last), @endif
                                @endforeach
                            </div>
                        @endif
                        @if($canEdit)
                            <div class="line-controls d-flex align-items-center gap-2 mt-2 no-print">
                                <button type="button" class="qty-btn" data-step="-1" aria-label="One less {{ $orderItem->display_name }}">−</button>
                                <button type="button" class="qty-btn" data-step="1" aria-label="One more {{ $orderItem->display_name }}">+</button>
                            </div>
                        @endif
                    </div>
                    <div class="fw-bold text-end line-total">₹{{ number_format($orderItem->total, 2) }}</div>
                </div>
            @endforeach
            
            <div class="dashed-line"></div>

            <div class="d-flex justify-content-between mb-1 text-muted">
                <span>Subtotal</span>
                <span>₹{{ number_format($order->total_amount, 2) }}</span>
            </div>
            @if($order->discount_amount > 0)
            <div class="d-flex justify-content-between mb-1 text-danger">
                <span>Discount</span>
                <span>-₹{{ number_format($order->discount_amount, 2) }}</span>
            </div>
            @endif
            
            @foreach($order->gstLines() as $gst)
            <div class="d-flex justify-content-between mb-1 text-muted">
                <span>{{ $gst['label'] }}</span>
                <span>₹{{ number_format($gst['amount'], 2) }}</span>
            </div>
            @endforeach

            <div class="d-flex justify-content-between mt-3 bg-light p-3 rounded-3" id="orderTotal">
                <h5 class="fw-bold mb-0">{{ $paid ? 'Total Paid' : ($closed ? 'Total' : 'To Pay') }}</h5>
                <h5 class="fw-bold text-success mb-0">₹{{ number_format($order->grand_total, 2) }}</h5>
            </div>

            <div class="mt-3 action-btns d-flex gap-2 justify-content-center">
                <button onclick="window.print()" class="btn btn-outline-dark rounded-pill py-2 flex-grow-1 fw-bold"><i class="fas fa-file-pdf me-2"></i> SAVE PDF</button>
                <button onclick="saveImage()" class="btn btn-outline-dark rounded-pill py-2 flex-grow-1 fw-bold"><i class="fas fa-image me-2"></i> SAVE IMAGE</button>
            </div>

            <div class="mt-3 text-center">
                <a href="{{ route('home') }}" class="btn btn-dark rounded-pill px-5 py-3 fw-bold shadow-sm w-100"><i class="fas fa-reply me-2"></i> PLACE ANOTHER ORDER</a>
            </div>
        </div>
    </div>

    @include('partials.realtime-scripts')
    <script>
    (function () {
        const shown = @json(['order_status' => $order->status, 'payment_status' => $order->payment_status, 'total' => (float) $order->grand_total]);
        const maxQuantity = {{ \App\Services\Orders\OrderPricer::MAX_QUANTITY }};
        const message = document.getElementById('orderMessage'), box = document.getElementById('changeBox');
        let feed = null, busy = false;

        @unless($closed)
        // Follow the order: the page is drawn again when the kitchen, the counter or a payment changes it
        feed = AppRealtime.subscribe('order', {
            url: @json(route('home.checkStatus', $order->order_number)),
            onData: function (now) {
                if (!busy && Object.keys(shown).some(key => shown[key] !== now[key])) location.reload();
            }
        });
        @endunless
        if (!box) return;

        const endsAt = Date.now() + {{ $secondsLeft }} * 1000;
        const timer = setInterval(function () {
            const left = Math.ceil((endsAt - Date.now()) / 1000);
            document.getElementById('secondsLeft').textContent = Math.max(0, left);
            if (left <= 0 && !busy) close();
        }, 250);

        function lines() { return [...document.querySelectorAll('[data-line]')]; }
        function wanted(line) { return parseInt(line.querySelector('.line-quantity').textContent, 10); }
        function draw(line, quantity) {
            line.querySelector('.line-quantity').textContent = quantity;
            line.firstElementChild.classList.toggle('line-removed', quantity === 0);
            line.parentElement.querySelector('.line-total').textContent = '₹' + (line.dataset.price * quantity).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        function close() {
            clearInterval(timer);
            box.remove();
            document.querySelectorAll('.line-controls').forEach(el => el.remove());
            lines().forEach(line => draw(line, parseInt(line.dataset.quantity, 10))); // what was not saved is not ordered
            document.getElementById('orderTotal').style.opacity = '';
        }
        function say(text, ok) {
            message.textContent = text;
            message.className = 'alert py-2 mt-3 small text-center no-print ' + (ok ? 'alert-success' : 'alert-danger');
        }
        function refreshButtons() {
            const changed = lines().some(line => wanted(line) !== parseInt(line.dataset.quantity, 10));
            const empty = lines().every(line => wanted(line) === 0);
            document.getElementById('saveChanges').classList.toggle('d-none', !changed || empty);
            document.getElementById('orderTotal').style.opacity = changed ? .35 : ''; // the server works out the new total
            if (empty) say('To remove every item, please cancel the order.', false); else message.classList.add('d-none');
            lines().forEach(function (line) {
                const [less, more] = line.querySelectorAll('.qty-btn');
                if (less) { less.disabled = wanted(line) <= 0; more.disabled = wanted(line) >= maxQuantity; }
            });
        }
        document.addEventListener('click', function (event) {
            const button = event.target.closest('.qty-btn');
            if (!button || busy) return;
            const line = button.closest('[data-line]');
            draw(line, Math.min(maxQuantity, Math.max(0, wanted(line) + parseInt(button.dataset.step, 10))));
            refreshButtons();
        });

        function send(url, body) {
            busy = true;
            box.querySelectorAll('button').forEach(button => button.disabled = true);
            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify(body)
            }).then(res => res.json().catch(() => ({})).then(function (data) {
                if (res.ok && data.status) {
                    say(data.message, true);
                    setTimeout(() => location.reload(), 900);
                    return;
                }
                say(data.message || 'Something went wrong. Please ask our staff.', false);
                if (res.status === 409 || res.status === 419) setTimeout(() => location.reload(), 2500); // out of date
                else again();
            })).catch(function () {
                say('No connection. Please try again.', false);
                again();
            });
        }
        function again() {
            busy = false;
            box.querySelectorAll('button').forEach(button => button.disabled = false);
        }
        document.getElementById('saveChanges').addEventListener('click', function () {
            const items = {};
            lines().forEach(line => { items[line.dataset.line] = wanted(line); });
            send(@json(route('home.order.update', $order->order_number)), { items: items });
        });
        document.getElementById('cancelOrder').addEventListener('click', function () {
            if (confirm('Cancel this order?')) send(@json(route('home.order.cancel', $order->order_number)), {});
        });
    })();
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            @if($upiId)
                let upiString = @json($upiUrl);
                new QRCode(document.getElementById("qrcode"), {
                    text: upiString,
                    width: 180,
                    height: 180,
                    colorDark : "#000000",
                    colorLight : "#ffffff",
                    correctLevel : QRCode.CorrectLevel.H
                });

                // Open the UPI app once, not each time this page reloads itself
                const opened = 'upi-opened-{{ $order->order_number }}';
                if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent) && !sessionStorage.getItem(opened)) {
                    sessionStorage.setItem(opened, '1');
                    setTimeout(() => {
                        window.location.href = upiString;
                    }, 1000);
                }
            @endif
        });

        function copyUPI() {
            const upiId = document.getElementById("upi_id_text").innerText;
            navigator.clipboard.writeText(upiId).then(() => {
                alert("UPI ID Copied: " + upiId);
            });
        }

        function saveImage() {
            const el = document.querySelector(".success-box");
            const btns = document.querySelector(".action-btns");
            const backBtn = document.querySelector(".btn-dark");
            
            // Hide buttons briefly for clean image
            btns.style.display = 'none';
            backBtn.style.display = 'none';
            
            html2canvas(el, { scale: 2, backgroundColor: "#ffffff" }).then(canvas => {
                let link = document.createElement('a');
                link.download = 'Receipt-{{ $order->order_number }}.png';
                link.href = canvas.toDataURL("image/png");
                link.click();
                
                // Show buttons again
                btns.style.display = 'flex';
                backBtn.style.display = 'inline-block';
            });
        }
    </script>
</body>
</html>

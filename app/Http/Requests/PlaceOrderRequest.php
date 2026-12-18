<?php

namespace App\Http\Requests;

use App\Models\PaymentGateway;
use App\Models\Tenant;
use Illuminate\Validation\Rule;

/**
 * An order from the online menu. Only these fields get through: a customer
 * cannot send a source, a status, a discount or a customer id.
 */
class PlaceOrderRequest extends StoreOrderRequest
{
    public function rules(): array
    {
        $tenant = app()->bound('tenant') ? app('tenant') : Tenant::first();
        $payu = PaymentGateway::where('tenant_id', $tenant->id)->where('gateway_name', 'PayU')->where('is_active', 1)->exists();

        $rules = [
            'order_type' => ['required', Rule::in($tenant->orderTypes())],
            'payment_method' => ['required', Rule::in($tenant->onlineMenuPaymentMethods($payu))],
            'table_token' => 'nullable|string|max:40',
            'street_address' => 'required_if:order_type,Home Delivery|nullable|string|max:255',
        ] + parent::rules();

        return collect($rules)->except(['customer_id', 'coupon_id', 'discount_amount'])->all();
    }

    public function messages(): array
    {
        return [
            'order_type.in' => 'This order type is not available right now.',
            'payment_method.in' => 'This payment method is currently unavailable. Please choose another one.',
            'street_address.required_if' => 'Please enter your delivery address.',
        ] + parent::messages();
    }

    protected function prepareForValidation()
    {
        parent::prepareForValidation();
        $this->merge([
            'order_type' => $this->order_type ?? 'Takeaway',
            'payment_method' => $this->payment_method ?? 'Cash',
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PaymentGateway;
use App\Models\Tenant;

class PaymentSettingsController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('settings.manage')) { // was: role_id in [1, 2], which breaks when role IDs differ per database
            abort(403, "Unauthorized access. Only Admins can modify payment settings.");
        }

        $tenant = app()->bound('tenant') ? app('tenant') : Tenant::first();
        if (!$tenant) {
            abort(404, "Tenant not found.");
        }

        // Fetch existing gateways for this tenant
        $gateways = PaymentGateway::where('tenant_id', $tenant->id)->get()->keyBy('gateway_name');

        return view('admin.settings.payments', compact('tenant', 'gateways'));
    }

    public function update(Request $request)
    {
        if (!auth()->user()->can('settings.manage')) { // was: role_id in [1, 2], which breaks when role IDs differ per database
            abort(403, "Unauthorized access. Only Admins can modify payment settings.");
        }

        $tenant = app()->bound('tenant') ? app('tenant') : Tenant::first();
        
        $data = $request->validate([
            'payu_key' => 'nullable|string|max:100',
            'payu_salt' => 'nullable|string|max:255',
            'payu_mode' => 'nullable|in:test,live',
            'payu_active' => 'nullable|boolean',
        ]);

        $before = PaymentGateway::where('tenant_id', $tenant->id)->where('gateway_name', 'PayU')->first();
        $old = ($before->settings ?? []) + ['key' => null, 'salt' => null, 'mode' => 'test'];
        $key = filled($data['payu_key'] ?? null) ? trim($data['payu_key']) : null;
        // The saved salt is never shown. Left empty it stays, but a salt belongs to one key only
        $salt = filled($data['payu_salt'] ?? null) ? trim($data['payu_salt']) : ($key !== null && $key === $old['key'] ? $old['salt'] : null);
        $active = $request->boolean('payu_active');

        if ($key !== null && $salt === null) {
            return redirect()->back()->withInput()->withErrors(['payu_salt' => 'Enter the salt that belongs to this merchant key.']);
        }
        if ($active && $key === null) {
            return redirect()->back()->withInput()->withErrors(['payu_key' => 'Enter your own PayU merchant key and salt before you switch PayU on.']);
        }

        // Update or Create PayU Gateway
        $after = PaymentGateway::updateOrCreate(
            ['tenant_id' => $tenant->id, 'gateway_name' => 'PayU'],
            ['settings' => ['key' => $key, 'salt' => $salt, 'mode' => $data['payu_mode'] ?? 'test'], 'is_active' => $active]
        );

        // Says that the key or salt changed, never what it is.
        $changes = [];
        foreach (['key' => 'payu_key', 'salt' => 'payu_salt'] as $name => $label) {
            if (($before->settings[$name] ?? null) !== ($after->settings[$name] ?? null)) {
                $changes[$label] = ['old' => null, 'new' => empty($after->settings[$name]) ? 'Removed' : 'Changed'];
            }
        }
        if (($before->settings['mode'] ?? null) !== $after->settings['mode']) {
            $changes['mode'] = ['old' => $before->settings['mode'] ?? null, 'new' => $after->settings['mode']];
        }
        if ((bool) ($before->is_active ?? false) !== (bool) $after->is_active) {
            $changes['is_active'] = ['old' => (bool) ($before->is_active ?? false), 'new' => (bool) $after->is_active];
        }
        if ($changes) {
            \App\Models\ActivityLog::record('updated', 'PaymentSettings', $after->id, 'PayU', $changes);
        }

        return redirect()->back()->with('success', 'Payment settings updated successfully!');
    }
}

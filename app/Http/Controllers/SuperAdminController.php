<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use App\Mail\TenantWelcomeMail;

class SuperAdminController extends Controller
{
    public function index(Request $request)
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);
        
        $tab = $request->get('tab', 'active');
        $query = Tenant::on('mysql')->orderBy('created_at', 'desc');

        if ($tab === 'archived') {
            $tenants = $query->onlyTrashed()->get();
        } else {
            $tenants = $query->get();
        }

        return view('admin.tenants.index', compact('tenants', 'tab'));
    }

    public function create()
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);
        return view('admin.tenants.create');
    }

    public function store(Request $request)
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);

        $request->validate([
            'name' => 'required|string|max:255',
            'subdomain' => ['required', 'regex:/^[A-Za-z0-9]{3,30}$/', 'unique:mysql.tenants,subdomain', $this->notReservedSubdomain()],
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8|confirmed',
            'expires_at' => 'nullable|date'
        ], [
            'subdomain.regex' => 'Subdomain: 3-30 letters or numbers only (it becomes the web address and the database name).',
        ]);

        $subdomain = strtolower($request->subdomain);

        $floorPlans = null;
        if ($request->has('floor_plans')) {
            $val = $request->floor_plans;
            $parsed = is_string($val) ? json_decode($val, true) : $val;
            if (is_array($parsed)) {
                $floorPlans = array_values(array_filter($parsed, function($item) {
                    return !empty($item['name']);
                }));
                if (empty($floorPlans)) $floorPlans = null;
            }
        }

        // Tenant record, database (MySQL or cPanel API), schema, roles and owner login
        try {
            $tenant = app(\App\Tenancy\TenantProvisioner::class)->provision([
                'name' => $request->name,
                'subdomain' => $subdomain,
                'is_active' => true,
                'disable_home_page' => $request->has('disable_home_page'),
                'expires_at' => $request->expires_at,
                'floor_plans' => $floorPlans,
            ], [
                'name' => 'Admin - ' . $request->name,
                'email' => $request->email,
                'password' => $request->password,
            ])->tenant;
        } catch (\App\Tenancy\Provisioning\ProvisioningException $e) {
            return back()->withInput()->withErrors(['general' => 'Could not create the cafe: ' . $e->getMessage()]);
        }

        try {
            // Send Welcome Email if requested
            if ($request->has('send_details')) {
                $loginUrl = app(\App\Tenancy\TenantManager::class)->urlFor($subdomain, '/login');
                
                try {
                    Mail::to($request->email)->send(new TenantWelcomeMail($tenant, $request->email, $request->password, $loginUrl));
                    \App\Models\EmailLog::log($request->email, 'Welcome to ' . $tenant->name, 'sent');
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Failed to send tenant email: " . $e->getMessage());
                    \App\Models\EmailLog::log($request->email, 'Welcome to ' . $tenant->name, 'failed', $e->getMessage());
                    // Don't fail the whole process if only mail fails
                    return redirect()->route('super-admin.tenants.index')->with('success', "Tenant '$subdomain' created successfully, but welcome email failed to send.");
                }
            }

            return redirect()->route('super-admin.tenants.index')->with('success', "Tenant '$subdomain' created successfully.");

        } catch (\Exception $e) {
            return back()->withInput()->withErrors(['general' => 'Critical error during setup: ' . $e->getMessage()]);
        }
    }

    public function edit($id)
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);
        $tenant = Tenant::on('mysql')->findOrFail($id);
        return view('admin.tenants.edit', compact('tenant'));
    }

    public function update(Request $request, $id)
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);
        $tenant = Tenant::on('mysql')->findOrFail($id);

        if ($request->has('custom_domain')) {
            $request->merge(['custom_domain' => $this->bareDomain($request->input('custom_domain'))]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'subdomain' => ['required', 'alpha_dash', 'unique:mysql.tenants,subdomain,' . $id, $this->notReservedSubdomain($tenant->subdomain)],
            'custom_domain' => ['nullable', 'max:190', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', 'unique:mysql.tenants,custom_domain,' . $id, $this->notAPlatformDomain()],
            'expires_at' => 'nullable|date'
        ], [
            'custom_domain.regex' => 'Enter only the domain, for example mycafe.com.',
            'custom_domain.unique' => 'Another store already uses this domain.',
        ]);

        $data = $request->only('name', 'subdomain', 'custom_domain', 'expires_at');
        $data['is_active'] = $request->has('is_active');
        $data['disable_home_page'] = $request->has('disable_home_page');

        // Save menu permissions — null means all menus on (backward-compatible)
        $submitted = (array) $request->input('enabled_menus', []);
        $data['enabled_menus'] = empty($submitted) && ! $request->has('menus_shown') ? null : Tenant::menusFromForm($submitted);

        if ($request->has('floor_plans')) {
            $val = $request->floor_plans;
            $parsed = is_string($val) ? json_decode($val, true) : $val;
            if (is_array($parsed)) {
                $filtered = array_values(array_filter($parsed, function($item) {
                    return !empty($item['name']);
                }));
                $data['floor_plans'] = empty($filtered) ? null : $filtered;
            } else {
                $data['floor_plans'] = null;
            }
        } else {
            $data['floor_plans'] = null;
        }
        
        $oldFloorPlans = $tenant->floor_plans;
        $tenant->update($data);

        // The tables themselves are in the cafe's own database
        try {
            app(\App\Tenancy\TenantManager::class)->run($tenant, fn () => app(\App\Services\Tables\FloorPlanTables::class)->apply($oldFloorPlans, $tenant->floor_plans));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Floor plan of '{$tenant->subdomain}' saved, but its tables were not updated: ".$e->getMessage());

            return redirect()->route('super-admin.tenants.index')->with('error', "Tenant saved, but its tables could not be updated. Please check the cafe's database.");
        }

        return redirect()->route('super-admin.tenants.index')->with('success', "Tenant updated successfully.");
    }

    public function toggleStatus($id)
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);
        $tenant = Tenant::on('mysql')->findOrFail($id);
        $tenant->is_active = !$tenant->is_active;
        $tenant->save();

        return back()->with('success', "Tenant status updated successfully.");
    }

    public function destroy($id)
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);
        $tenant = Tenant::on('mysql')->findOrFail($id);
        
        // Prevent deleting the currently active tenant instance
        if (app()->bound('tenant') && app('tenant')->id == $tenant->id) {
            return back()->with('error', "Deletion blocked: You cannot delete the tenant ('{$tenant->subdomain}') you are currently logged into.");
        }

        $tenant->delete();

        return redirect()->route('super-admin.tenants.index')->with('success', "Tenant '{$tenant->subdomain}' has been moved to archive.");
    }

    public function restore($id)
    {
        if (!auth()->user()->isSuperAdmin()) abort(403);
        $tenant = Tenant::on('mysql')->onlyTrashed()->findOrFail($id);
        $tenant->restore();

        return redirect()->route('super-admin.tenants.index', ['tab' => 'archived'])->with('success', "Tenant '{$tenant->subdomain}' has been restored.");
    }

    /** "https://www.MyCafe.com/menu" => "mycafe.com" */
    private function bareDomain(?string $value): ?string
    {
        $value = preg_replace(['#^[a-z]+://#', '#[/:?\#].*$#', '#^www\.#', '#\.$#'], '', strtolower(trim((string) $value)));

        return $value === '' ? null : $value;
    }

    /** Validation rule: our own domain and its subdomains belong to the platform. */
    private function notAPlatformDomain(): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) {
            $base = app(\App\Tenancy\HostResolver::class)->baseDomain();
            $hosts = [$base, config('tenancy.central_host'), config('tenancy.admin_host')];

            if ($base !== '' && (in_array($value, $hosts, true) || str_ends_with($value, '.'.$base))) {
                $fail('This is a domain of the platform. Enter the store\'s own domain, for example mycafe.com.');
            }
        };
    }

    /**
     * Validation rule: the subdomain is not reserved for the platform
     * (admin, posapp, www, mail ...). An existing tenant may keep its current one.
     */
    private function notReservedSubdomain(?string $current = null): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($current) {
            $value = strtolower((string) $value);
            if ($current !== null && $value === strtolower($current)) {
                return;
            }
            $hosts = app(\App\Tenancy\HostResolver::class);
            if ($hosts->isReserved($value) && $value !== $hosts->demoSubdomain()) {
                $fail("The subdomain '$value' is reserved for the platform. Please choose another.");
            }
        };
    }
}

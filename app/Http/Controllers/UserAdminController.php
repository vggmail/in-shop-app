<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Role;
use Illuminate\Support\Facades\Hash;
use App\Traits\LogsActivity;

class UserAdminController extends Controller {
    protected $repo;

    public function __construct(\App\Repositories\UserRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index() {
        $user = auth()->user();
        $isSuper = $user->isSuperAdmin();

        $usersQuery = User::with('role');
        if (!$isSuper) {
            $usersQuery->whereHas('role', function($q) {
                $q->where('name', '!=', 'Super Admin');
            });
        }
        $users = $usersQuery->get();

        $rolesQuery = Role::query();
        if (!$isSuper) {
            $rolesQuery->where('name', '!=', 'Super Admin');
        }
        if (!$user->isAdmin()) {
            // Only the owner (Admin) may hand out the Admin role.
            $rolesQuery->where('name', '!=', 'Admin');
        }
        $roles = $rolesQuery->get();

        return view("admin.users.index", compact("users", "roles"));
    }
    public function store(Request $request) {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|min:8',
            'role_id' => 'required|exists:roles,id'
        ]);

        $selectedRole = Role::find($request->role_id);
        if ($selectedRole->name === 'Super Admin' && !auth()->user()->isSuperAdmin()) {
            abort(403, "You are not authorized to create a Super Admin.");
        }
        $this->guardAdminRole($selectedRole);

        $user = User::withTrashed()->where("email", $request->email)->first();
        
        if ($user) {
            if (!$user->trashed()) {
                return redirect()->back()->withErrors(['email' => 'This email is already in use by an active staff member.'])->withInput();
            }
            
            // Re-activate previously deleted user
            $user->restore();
            $user->update([
                'name' => $request->name,
                'password' => Hash::make($request->password),
                'role_id' => $request->role_id,
                'phone' => $request->phone
            ]);
            ActivityLog::record('restored', 'User', $user->id, $user->name, ['role' => ['old' => null, 'new' => $selectedRole->name]]);

            return redirect()->back()->with("success", "Previously deleted staff account (" . $request->email . ") has been restored.");
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role_id' => $request->role_id,
            'phone' => $request->phone
        ]);

        ActivityLog::record('created', 'User', $user->id, $user->name, ['role' => ['old' => null, 'new' => $selectedRole->name]]);

        return redirect()->back()->with("success", "User added successfully");
    }

    public function update(Request $request, $id) {
        $user = User::findOrFail($id);

        if ($user->isSuperAdmin() && !auth()->user()->isSuperAdmin()) {
            abort(403, "You cannot modify a Super Admin account.");
        }
        $this->guardAdminAccount($user);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $id,
            'role_id' => 'required|exists:roles,id'
        ]);

        $selectedRole = Role::find($request->role_id);
        if ($selectedRole->name === 'Super Admin' && !auth()->user()->isSuperAdmin()) {
            abort(403, "You cannot promote a user to Super Admin.");
        }
        $this->guardAdminRole($selectedRole);
        $user->name = $request->name;
        $user->email = $request->email;
        if($request->password) {
            $user->password = Hash::make($request->password);
        }
        $oldRole = Role::find($user->role_id)?->name;
        $user->role_id = $request->role_id;
        $user->phone = $request->phone;

        $changes = ActivityLog::changesOf($user); // never the password itself
        if ($oldRole !== $selectedRole->name) {
            $changes['role'] = ['old' => $oldRole, 'new' => $selectedRole->name];
        }
        if ($request->password) {
            $changes['sign_in'] = ['old' => null, 'new' => 'New password set'];
        }
        $user->save();
        if ($changes) {
            ActivityLog::record('updated', 'User', $user->id, $user->name, $changes);
        }

        return redirect()->back()->with("success", "User updated successfully");
    }

    public function destroy($id) {
        $user = User::findOrFail($id);
        
        if ($user->isSuperAdmin() && !auth()->user()->isSuperAdmin()) {
            abort(403, "You cannot delete a Super Admin account.");
        }
        $this->guardAdminAccount($user);

        $isSelf = ($id == auth()->id());
        
        ActivityLog::record('deleted', 'User', $user->id, $user->name);
        User::destroy($id);
        
        if ($isSelf) {
            auth()->logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
            return redirect()->route('login')->with("status", "Your account has been deleted.");
        }
        
        return redirect()->back()->with("success", "User deleted successfully");
    }

    /**
     * Staff with users.manage (e.g. a Manager or HR) must not be able to hand
     * out the owner role, or they could grant themselves full access.
     */
    private function guardAdminRole(Role $role): void
    {
        if ($role->name === 'Admin' && !auth()->user()->isAdmin()) {
            abort(403, "Only the store admin can assign the Admin role.");
        }
    }

    /** Only the store admin can change or delete an Admin account. */
    private function guardAdminAccount(User $user): void
    {
        if ($user->isAdmin() && !auth()->user()->isAdmin()) {
            abort(403, "Only the store admin can change an Admin account.");
        }
    }
}

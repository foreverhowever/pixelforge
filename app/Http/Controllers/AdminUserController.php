<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\PasswordValidationRules;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Jetstream\Contracts\DeletesUsers;

class AdminUserController extends Controller
{
    use PasswordValidationRules;

    public function index(): Response
    {
        return Inertia::render('Admin/Users/Index', [
            'users' => User::query()->orderBy('name')->orderBy('id')
                ->paginate(25, ['id', 'name', 'email', 'is_admin']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Users/Edit', ['user' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = new User;
        $this->saveUser($request, $user);

        return to_route('admin.users.index')->with('message', 'User created.');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('Admin/Users/Edit', [
            'user' => $user->only(['id', 'name', 'email', 'is_admin']),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->saveUser($request, $user);

        return to_route('admin.users.index')->with('message', 'User updated.');
    }

    public function destroy(Request $request, User $user, DeletesUsers $deletesUsers): RedirectResponse
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages(['user' => 'You cannot delete your own account here.']);
        }

        try {
            $deletesUsers->delete($user);
        } catch (ValidationException) {
            throw ValidationException::withMessages([
                'user' => 'Users with generation or billing history cannot be deleted.',
            ]);
        }

        return to_route('admin.users.index')->with('message', 'User deleted.');
    }

    private function saveUser(Request $request, User $user): void
    {
        $uniqueEmail = Rule::unique(User::class);
        if ($user->exists) {
            $uniqueEmail->ignore($user);
        }

        $passwordRules = $this->passwordRules();
        if ($user->exists) {
            $passwordRules[0] = 'nullable';
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $uniqueEmail],
            'password' => $passwordRules,
            'is_admin' => ['required', 'boolean'],
        ]);

        if ($request->user()->is($user) && ! $data['is_admin']) {
            throw ValidationException::withMessages(['is_admin' => 'You cannot remove your own admin access.']);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->fill($data);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->is_admin = $data['is_admin'];
        $user->save();
    }
}

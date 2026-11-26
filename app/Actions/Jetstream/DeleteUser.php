<?php

namespace App\Actions\Jetstream;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Contracts\DeletesUsers;

class DeleteUser implements DeletesUsers
{
    /**
     * Delete the given user.
     */
    public function delete(User $user): void
    {
        if ($user->generations()->exists() || $user->ledgerEntries()->exists()) {
            throw ValidationException::withMessages([
                'password' => 'This account has billing history and cannot be deleted. Please contact an administrator.',
            ])->errorBag('deleteUser');
        }

        $user->deleteProfilePhoto();
        $user->tokens->each->delete();
        $user->delete();
    }
}

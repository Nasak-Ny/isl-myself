<?php

namespace App\Http\Controllers;

use App\Actions\DeleteAccount;
use App\Models\User;
use App\Support\AccountAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DeleteAccountController extends Controller
{
    public function __invoke(Request $request, DeleteAccount $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $validated = Validator::make($request->only(['password', 'acknowledge']), [
                'password' => ['required', 'string', 'max:4096'],
                'acknowledge' => ['accepted'],
            ], [
                'acknowledge.accepted' => __('Acknowledge permanent deletion to continue.'),
            ], [
                'password' => __('Current password'),
            ])->validate();

            $deleted = $action->delete($user->id, $user->auth_version, $validated['password']);
        } catch (ValidationException $failure) {
            return redirect()->route('account-data.edit', status: 303)->withErrors($failure->errors(), 'accountDeletion');
        } catch (Throwable) {
            Log::warning('Self-service account deletion failed.');

            return redirect()->route('account-data.edit', status: 303)->withErrors([
                'account' => __('Your account could not be deleted. Please try again.'),
            ], 'accountDeletion');
        }

        AccountAuthentication::endSession($request, $user);
        $response = redirect()->route('home', status: 303);
        if ($deleted) {
            $response->with('status', 'account-deleted');
        }

        return $response;
    }
}

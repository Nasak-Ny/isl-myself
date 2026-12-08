<?php

namespace App\Http\Controllers;

use App\Actions\ExportAccountData;
use App\Models\User;
use App\Support\AccountAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ExportAccountDataController extends Controller
{
    public function __invoke(Request $request, ExportAccountData $export): RedirectResponse|StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $stream = null;
        $lock = null;
        $locked = false;
        $ready = false;

        try {
            $lock = Cache::lock('account-data-export:'.$user->id, 300);
            $locked = $lock->get();
            if (! $locked) {
                return $this->failed(__('An export is already being prepared. Try again shortly.'));
            }

            $stream = @tmpfile();
            if ($stream === false) {
                throw new RuntimeException('The private export stream could not be opened.');
            }
            $generatedAt = now()->utc();
            $export->write($user->id, $stream, $generatedAt);
            $length = ftell($stream);
            if ($length === false || ! @fflush($stream) || ! rewind($stream)) {
                throw new RuntimeException('The prepared export could not be read.');
            }

            $current = User::query()->useWritePdo()->find($user->id, ['id', 'email_verified_at', 'suspended_at', 'auth_version']);
            if ($current === null || $current->isSuspended() || $current->auth_version !== $user->auth_version) {
                AccountAuthentication::endSession($request, $user);

                return redirect()->route($current?->isSuspended() ? 'account.suspended' : 'login', status: 303);
            }
            if (! $current->hasVerifiedEmail()) {
                return redirect()->route('verification.notice', status: 303);
            }
            if (now()->timestamp - $request->session()->get('auth.password_confirmed_at', 0) > (int) config('auth.password_timeout')) {
                return redirect()->route('account-data.edit', status: 303);
            }

            $response = response()->streamDownload(static function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            }, 'isl-myself-export-'.$generatedAt->toDateString().'.json', [
                'Content-Type' => 'application/json',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Length' => (string) $length,
            ]);

            $signal = $request->input('download_signal');
            if (is_string($signal) && preg_match('/\A[a-zA-Z0-9]{24}\z/', $signal)) {
                $response->headers->setCookie(Cookie::make(
                    'account_export_'.$signal, 'ready', 1, $request->getBaseUrl().'/settings/account-data',
                    secure: $request->isSecure(), httpOnly: false, sameSite: 'strict',
                ));
            }

            $ready = true;

            return $response;
        } catch (Throwable) {
            Log::warning('Account data export preparation failed.');

            return $this->failed(__('Your export could not be prepared. Please try again.'));
        } finally {
            if (! $ready && is_resource($stream)) {
                fclose($stream);
            }
            if ($locked && $lock !== null) {
                try {
                    $lock->release();
                } catch (Throwable) {
                    Log::warning('Account data export lock could not be released.');
                }
            }
        }
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('account-data.edit', status: 303)->withErrors(['export' => $message]);
    }
}

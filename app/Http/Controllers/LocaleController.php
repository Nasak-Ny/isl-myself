<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('app.supported_locales')))],
        ])['locale'];

        $user = $request->user();

        if ($user instanceof User) {
            $user->locale = $locale;
            $user->save();
        } else {
            $request->session()->put('locale', $locale);
        }

        $previous = url()->previous();
        $root = $request->root();

        return $previous === $root || str_starts_with($previous, $root.'/')
            ? redirect()->to($previous)
            : redirect()->route('home');
    }
}

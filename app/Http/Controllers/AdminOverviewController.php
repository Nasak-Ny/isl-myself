<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AdminOverviewController extends Controller
{
    public function __invoke(): View
    {
        $accounts = Gate::allows('manage-users') ? User::query()
            ->selectRaw('count(*) as aggregate, count(suspended_at) as suspended_count')->toBase()->first() : null;
        $catalogs = Gate::allows('manage-shared-catalogs') ? [
            'exercises' => Exercise::query()->whereNull('user_id')->whereNull('archived_at')->count(),
            'foods' => Food::query()->whereNull('user_id')->whereNull('archived_at')->count(),
            'servings' => FoodServing::query()->whereNull('user_id')->whereNull('archived_at')
                ->whereHas('food', fn (Builder $food): Builder => $food->whereNull('user_id')->whereNull('archived_at'))->count(),
        ] : null;

        return view('admin.overview', ['accounts' => $accounts, 'catalogs' => $catalogs]);
    }
}

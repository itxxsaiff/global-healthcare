<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Plan;
use App\Support\Guides;
use App\Support\LegalPages;
use Illuminate\View\View;

class PageController extends Controller
{
    public function show(Page $page): View
    {
        return view('public.page', compact('page'));
    }

    public function contact(): View
    {
        return view('public.contact', [
            'policies' => Page::query()->whereIn('slug', array_keys(LegalPages::PAGES))->pluck('title', 'slug'),
        ]);
    }

    /** Help centre: the short how-to guides. */
    public function help(): View
    {
        return view('public.help', ['guides' => Guides::all()]);
    }

    public function guide(string $slug): View
    {
        $guide = Guides::get($slug) ?? abort(404);

        return view('public.guide', ['slug' => $slug, 'guide' => $guide, 'others' => collect(Guides::all())->except($slug)]);
    }

    public function forPractitioners(): View
    {
        $plans = Plan::query()->active()->get()->groupBy(fn ($p) => $p->market->value);

        return view('public.for-practitioners', compact('plans'));
    }
}

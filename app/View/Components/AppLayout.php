<?php

namespace App\View\Components;

use App\Services\ReadingPassService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /** @param  bool  $plain  Keep the normal look on this page even while a season is on, as for sad news. */
    public function __construct(public bool $plain = false) {}

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.app', [
            'navbarReadingPass' => app(ReadingPassService::class)->allowance(Auth::user()),
        ]);
    }
}

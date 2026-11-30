<?php

namespace App\Http\Controllers;

use App\Services\ProductionFund;
use Inertia\Inertia;
use Inertia\Response;

/** The Fields of Sorrow game page, with its production fund. */
class FieldsOfSorrowController extends Controller
{
    public const DESCRIPTION = 'A single-player First World War shooter from SiedeStudios. You serve with the East Pennine Regiment, and your decisions change how the campaign plays out and ends.';

    public function __invoke(ProductionFund $fund): Response
    {
        // Drop the opening film at this path and the studio section shows it instead of the ident.
        $intro = is_file(public_path('video/fields-of-sorrow/intro.mp4'));

        return Inertia::render('FieldsOfSorrow/Index', [
            'fund' => [
                'open' => $fund->isOpen(),
                'currency' => $fund->currency(),
                'presets' => $fund->presets(),
                'min' => $fund->min(),
                'max' => $fund->max(),
                'goal' => $fund->goal(),
                ...$fund->totals(),
                'supporters' => $fund->supporters(),
            ],
            'film' => [
                'intro' => $intro,
                'src' => asset('video/fields-of-sorrow/'.($intro ? 'intro.mp4' : 'siedestudios-splash.mp4')),
                'poster' => asset('images/fields-of-sorrow/splash-poster.jpg'),
            ],
        ])->withViewData('meta', [
            'title' => 'Fields of Sorrow · A story-driven First World War shooter',
            'description' => self::DESCRIPTION,
            'image' => asset('images/fields-of-sorrow/og.jpg'),
            'theme' => '#12110d',
        ]);
    }
}

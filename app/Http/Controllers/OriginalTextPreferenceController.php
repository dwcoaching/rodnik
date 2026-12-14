<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\UpdateOriginalTextPreferenceAction;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class OriginalTextPreferenceController extends Controller
{
    public function __invoke(Request $request, UpdateOriginalTextPreferenceAction $updatePreference): Response
    {
        $updatePreference($request->user(), $request->user(), $request->only('show_original'));

        return response()->noContent();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePasswordResetLinkRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;

final class PasswordResetLinkController extends Controller
{
    /**
     * Emails the same link as the website's form. The answer never says whether the account
     * exists, and the email goes out after it, so the response time does not tell either.
     */
    public function store(StorePasswordResetLinkRequest $request): Response
    {
        $email = $request->validated('email');

        dispatch(function () use ($email): void {
            Password::broker(config('fortify.passwords'))->sendResetLink(['email' => $email]);
        })->afterResponse();

        return response()->noContent(202);
    }
}

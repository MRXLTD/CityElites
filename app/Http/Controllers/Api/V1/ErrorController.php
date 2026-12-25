<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ops\ErrorLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ErrorController extends Controller
{
    /**
     * Report an error
     *
     * What broke in a browser or in the iPhone app, for the team (Admin →
     * Errors). Signed in or not. No text a member typed belongs in here.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'in:web,iphone'],
            'message' => ['required', 'string', 'max:1000'],
            'stack' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'page' => ['sometimes', 'nullable', 'string', 'max:300'],
            'version' => ['sometimes', 'nullable', 'string', 'max:30'],
            'device' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        ErrorLog::client($data['source'], $data, $request->user('sanctum'));

        return response()->noContent();
    }
}

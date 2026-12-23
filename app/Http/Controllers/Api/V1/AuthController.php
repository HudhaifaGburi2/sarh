<?php

namespace App\Http\Controllers\Api\V1;

use App\Drivers\DriverProfile;
use App\Http\Controllers\Controller;
use App\Http\Resources\DriverProfileResource;
use App\Loyalty\Invitations;
use App\PhoneLogin\PhoneLogin;
use App\Support\Digits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function requestCode(Request $request, PhoneLogin $login): JsonResponse
    {
        $phone = $login->request((string) $request->string('phone'), $request->ip());

        return response()->json(['phone' => $phone, 'expires_in' => 60 * (int) config('sarh.phone_login.minutes'), 'resend_in' => 60], 202);
    }

    public function verify(Request $request, PhoneLogin $login): DriverProfileResource
    {
        $code = (string) preg_replace('/\D+/', '', Digits::latin((string) $request->string('code')));
        $user = $login->verify((string) $request->string('phone'), $code);

        $driver = DriverProfile::for($user);
        Invitations::accept($driver, (string) $request->string('from'));

        return new DriverProfileResource($driver);
    }

    public function logout(): Response
    {
        PhoneLogin::signOut();

        return response()->noContent();
    }
}

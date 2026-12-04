<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Http\Services\Auth\LoginChallengeService;
use App\Http\Services\Auth\LoginDecryptor;
use Illuminate\Http\Request;
use App\Http\Traits\ApiResponse;
use Illuminate\Support\Facades\Validator;
class AuthController extends Controller
{
    //
    use ApiResponse;
    public function __construct(
        protected LoginChallengeService $loginChallengeService,
        protected LoginDecryptor $loginDecryptor,
    ) {}

    public function AdminLogin(LoginRequest $request)
    {
        return $this->login($request, ['admin']);
    }

    public function OperationLogin(LoginRequest $request)
    {
        return $this->login($request, User::OPERATIONS_ROLES);
    }
    public function challenge()
    {
        $response=  $this->loginChallengeService->challenge();
        return response()->json($response)->header('Cache-Control', 'no-store');
    }
    private function login(LoginRequest $request,$role)
    {
        // 1. LoginRequest already validated the outer JSON containing "jwe".
        $jwe = $request->validated('body.jwe');
        // 2. Open it using the decryptor you already wrote.
        $plaintext = $this->loginDecryptor->decrypt($jwe);

        // 3. Now Laravel can see and validate the actual login fields.
        $validated=Validator::make(['login'=>$plaintext],[
            'login' => ['required', 'array:user_name,password,challenge'],
            'login.user_name'=>'required|string',
            'login.password'=>'required|string',
            'login.challenge' => [
                'required',
                'string',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
        ])->validate();
        $credentials = $validated['login'];
        // 4. Spend the ticket before checking the password.
        if (!$this->loginChallengeService->consume($credentials['challenge'])) {
            return response()->json(['message' => 'Login failed.'], 401);
        }
        // 5. Laravel checks the account and password. Tymon issues the JWT.
        $token = auth('api')->attempt([
            'user_name' => $credentials['user_name'],
            'password' => $credentials['password'],
            'status' => 'active',
            fn ($query) => $query->whereIn('role', $role),
        ]);

        if (!$token) {
            return response()->json(['message' => 'Login failed.'], 401);
        }
        $user = auth('api')->user();

        $request->session()->regenerate();

        return response()
            ->json([
                'user' => $user->only([
                    'id', 'name', 'user_name', 'role', 'status',
                ]),
            ])
            ->header('Cache-Control', 'no-store')
            ->cookie(
                config('operationPortal.cookie'),
                $token,
                (int) config('jwt.ttl'),
                '/api',
                null,
                (bool) config('session.secure'),
                true,
                false,
                config('session.same_site', 'strict')
            );

    }


    public function logout(Request $request)
    {
        auth('api')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()
            ->noContent()
            ->withoutCookie(config('operationPortal.cookie'), '/api');
    }
}

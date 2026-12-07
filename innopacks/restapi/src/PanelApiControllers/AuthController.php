<?php
/**
 * Copyright (c) Since 2024 InnoCMS - All Rights Reserved
 *
 * @link       https://www.innocms.com
 * @author     InnoCMS <team@innoshop.com>
 * @license    https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace InnoCMS\Restapi\PanelApiControllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InnoCMS\Common\Models\Admin;
use InnoCMS\Panel\Auth\LoginRateLimiter;
use InnoCMS\Panel\Auth\TotpManager;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Unauthenticated;

#[Group('Panel - Authentication')]
class AuthController extends BaseController
{
    /**
     * @param  Request  $request
     * @return mixed
     */
    #[Endpoint('Admin login')]
    #[Unauthenticated]
    #[BodyParam('email', 'string', required: true, example: 'admin@example.com')]
    #[BodyParam('password', 'string', required: true, example: 'password')]
    public function login(Request $request): mixed
    {
        try {
            $email = (string) $request->input('email', '');
            $ip    = (string) $request->ip();
            if (LoginRateLimiter::tooManyPasswordAttempts($email, $ip)) {
                throw ValidationException::withMessages(['email' => ['Too many login attempts. Please try again later.']]);
            }
            if (! Auth::guard('admin')->attempt($request->only(['email', 'password']))) {
                LoginRateLimiter::hitPasswordFailure($email, $ip);
                throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
            }
            LoginRateLimiter::clearPassword($email, $ip);
            $admin = Auth::guard('admin')->user();
            if (! $admin instanceof Admin) {
                throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
            }
            if (TotpManager::isEnabled($admin) || (bool) config('panel.security.force_2fa', false)) {
                Auth::guard('admin')->logout();
                throw ValidationException::withMessages(['email' => ['Two-factor authentication is required. Please sign in through the panel login.']]);
            }
            $token = $admin->createToken('admin-token')->plainTextToken;

            return create_json_success(['token' => $token]);
        } catch (\Exception $e) {
            return json_fail($e->getMessage());
        }
    }

    /**
     * @param  Request  $request
     * @return mixed
     */
    #[Endpoint('Get current admin')]
    public function admin(Request $request): mixed
    {
        $user = $request->user();

        return read_json_success($user);
    }
}

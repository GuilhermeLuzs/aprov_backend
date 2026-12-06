<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as Status;
use Throwable;

class PasswordResetController extends Controller
{
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $active = User::query()->where('email', $email)->where('status', UserStatus::Active)->exists();

        if ($active) {
            try {
                Password::broker()->sendResetLink(['email' => $email]);
            } catch (Throwable $failure) {
                report($failure);
            }
        }

        return $this->sendResponse(null, 'Se houver uma conta com esse e-mail, enviamos um link para criar uma senha nova.');
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $resetUser = null;

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'token'),
            function (User $user, string $password) use (&$resetUser) {
                DB::transaction(function () use ($user, $password) {
                    $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                    $user->tokens()->delete();
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                });
                $resetUser = $user;
            }
        );

        if ($status !== Password::PASSWORD_RESET || ! $resetUser) {
            return $this->sendError('Este link não vale mais. Peça um novo na tela de login.', [], Status::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->sendResponse(
            ['audience' => $resetUser->role === UserRole::Customer ? 'app' : 'panel'],
            'Senha alterada. Entre com a senha nova.'
        );
    }
}

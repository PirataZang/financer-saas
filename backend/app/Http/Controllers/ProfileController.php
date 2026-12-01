<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Service\AuthService;
use App\Service\FileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Meu perfil: what anyone may change on their own account without a permission (name, password, photo).
 * E-mail, situação and permissões stay with Usuários (users.update / users.permissions). Every action answers
 * with the session payload, so the header updates at once.
 */
class ProfileController extends Controller
{
    public function __construct(private AuthService $auth, private FileService $files)
    {
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'password' => 'nullable|string|min:8|max:255|confirmed',
            'current_password' => 'required_with:password|nullable|string|max:255',
        ]);

        if (!empty($validated['password'])) {
            if ($user->master) {
                throw ValidationException::withMessages(['password' => ['A senha de uma conta master só é alterada no banco de dados.']]);
            }
            // A session left open on someone else's screen must not be enough to take the account.
            if (!Hash::check($validated['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => ['Senha atual incorreta.']]);
            }
        }

        // A new password ends every session (User::booted); this one is the person who just typed both passwords.
        $session = $user->only(['token', 'expire_at']);
        $user->fill(array_filter(['name' => $validated['name'], 'password' => $validated['password'] ?? null]))->save();
        $user->forceFill($session)->save();

        return response()->json($this->auth->sessionUser($user));
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate(['image' => FileService::SQUARE_IMAGE_RULES]);

        return $this->setAvatar($request->user(), $request->file('image'));
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        return $this->setAvatar($request->user(), null);
    }

    private function setAvatar(User $user, ?UploadedFile $image): JsonResponse
    {
        // Under the user's own company, also for a master working in another one.
        Company::as($user->company_id, fn () => $this->files->replace($user, 'avatar_file_id', $image, 'avatars'));

        return response()->json($this->auth->sessionUser($user->load('avatar')));
    }
}

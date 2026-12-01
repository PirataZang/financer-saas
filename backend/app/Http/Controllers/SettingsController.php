<?php

namespace App\Http\Controllers;

use App\Attributes\Permission;
use App\Enums\TransactionStatus;
use App\Service\BotActivationService;
use App\Service\CompanyMailService;
use App\Service\FileService;
use App\Service\PortalService;
use App\Service\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configurações (tabs). Company tabs act on the current company and each needs its own permission;
 * Preferências is the user's own and needs none.
 */
class SettingsController extends Controller
{
    public function __construct(
        protected SettingsService $settingsService,
        protected BotActivationService $activationService,
        protected CompanyMailService $mailService,
    ) {
    }

    #[Permission('settings.company')]
    public function company(): JsonResponse
    {
        $company = $this->settingsService->company();
        $company->portalSlug(); // created on first read, so the Empresa tab can show the portal link

        return response()->json($company);
    }

    #[Permission('settings.company')]
    public function updateCompany(Request $request): JsonResponse
    {
        $validated = $request->validate($this->settingsService->companyRules());

        return response()->json($this->settingsService->updateCompany($validated));
    }

    /** The company's logo. The screen fits it into a small transparent square before sending. */
    #[Permission('settings.company')]
    public function uploadLogo(Request $request, FileService $files): JsonResponse
    {
        $request->validate(['image' => FileService::SQUARE_IMAGE_RULES]);
        $company = $this->settingsService->company();
        $files->replace($company, 'logo_file_id', $request->file('image'), 'logos');

        return response()->json($company->load('logo'));
    }

    #[Permission('settings.company')]
    public function deleteLogo(FileService $files): JsonResponse
    {
        $company = $this->settingsService->company();
        $files->replace($company, 'logo_file_id', null, 'logos');

        return response()->json($company->load('logo'));
    }

    #[Permission('settings.appearance')]
    public function updateAppearance(Request $request): JsonResponse
    {
        $validated = $request->validate($this->settingsService->sectionRules('appearance'));

        return response()->json($this->settingsService->updateSection('appearance', $validated));
    }

    /** Current values + the status options (the tab may be open without finance.transaction.view). */
    #[Permission('settings.finance')]
    public function finance(): JsonResponse
    {
        return response()->json([
            'values' => SettingsService::for($this->settingsService->company())['finance'],
            'statuses' => TransactionStatus::options(),
        ]);
    }

    #[Permission('settings.finance')]
    public function updateFinance(Request $request): JsonResponse
    {
        $validated = $request->validate($this->settingsService->sectionRules('finance'));

        return response()->json($this->settingsService->updateSection('finance', $validated));
    }

    /** Payment info + the portal address (/portal/<slug>, created on first visit). */
    #[Permission('settings.portal')]
    public function portal(): JsonResponse
    {
        $company = $this->settingsService->company();

        return response()->json([
            'values' => SettingsService::for($company)['portal'],
            'slug' => $company->portalSlug(),
        ]);
    }

    #[Permission('settings.portal')]
    public function updatePortal(Request $request): JsonResponse
    {
        $validated = $request->validate($this->settingsService->sectionRules('portal'));

        return response()->json($this->settingsService->updateSection('portal', $validated));
    }

    /** Portal do cliente › E-mail: who the customer's e-mails come from (password never returned). */
    #[Permission('settings.portal')]
    public function portalMail(): JsonResponse
    {
        return response()->json($this->mailService->overview($this->settingsService->company()));
    }

    #[Permission('settings.portal')]
    public function updatePortalMail(Request $request): JsonResponse
    {
        $company = $this->settingsService->company();
        $validated = $request->validate($this->mailService->rules($company));

        return response()->json($this->mailService->update($company, $validated));
    }

    /** Sends a test with the saved settings to the company's contact e-mail (or, without one, the logged user's). */
    #[Permission('settings.portal')]
    public function testPortalMail(Request $request): JsonResponse
    {
        $company = $this->settingsService->company();
        $to = $this->mailService->settings($company)['reply_to'] ?: $request->user()->email;
        $this->mailService->sendTest($company, PortalService::brandName($company), $to);

        return response()->json(['message' => "E-mail de teste enviado para {$to}."]);
    }

    #[Permission('settings.telegram')]
    public function telegram(): JsonResponse
    {
        return response()->json($this->activationService->overview($this->settingsService->company()));
    }

    #[Permission('settings.telegram')]
    public function regenerateTelegramCode(): JsonResponse
    {
        $company = $this->settingsService->company();
        $this->activationService->regenerateCode($company);

        return response()->json($this->activationService->overview($company));
    }

    #[Permission('settings.telegram')]
    public function revokeTelegramCode(): JsonResponse
    {
        $company = $this->settingsService->company();
        $this->activationService->revokeCode($company);

        return response()->json($this->activationService->overview($company));
    }

    #[Permission('settings.telegram')]
    public function updateTelegramAccount(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['revoked' => 'required|boolean']);

        return response()->json($this->activationService->setRevoked($id, $validated['revoked']));
    }

    #[Permission('settings.telegram')]
    public function removeTelegramAccount(int $id): JsonResponse
    {
        $this->activationService->remove($id);

        return response()->json(['message' => 'Vínculo removido.']);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate($this->settingsService->preferenceRules());

        return response()->json($this->settingsService->updatePreferences($request->user(), $validated));
    }
}

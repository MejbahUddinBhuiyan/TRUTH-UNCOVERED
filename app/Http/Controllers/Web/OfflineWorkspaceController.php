<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\ReportStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\OfflineWorkspaceRequest;
use App\Services\OfflineRecoveryService;
use App\Services\OfflineWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OfflineWorkspaceController extends Controller
{
    public function __construct(private readonly OfflineWorkspaceService $workspace) {}

    public function context(Request $request): JsonResponse
    {
        $user = $request->user();
        $citizen = $user && ! $user->isAdmin();
        $ready = $citizen && $user->offline_access_revoked_at === null
            && is_string($user->offline_account_id) && Str::isUuid($user->offline_account_id);

        return $this->json([
            'owner' => $user && ! $user->isAdmin() ? (string) $user->id : null,
            'email' => $user && ! $user->isAdmin() ? $user->email : null,
            'account_id' => $ready ? $user->offlineAccountId() : null,
            'offline_status' => $citizen ? ($ready ? 'ready' : 'revoked') : null,
            'csrf_token' => csrf_token(),
            'role' => $user ? ($user->isAdmin() ? 'admin' : 'citizen') : 'guest',
        ]);
    }

    public function publicKey(OfflineRecoveryService $recovery): JsonResponse
    {
        return $this->json($recovery->publicKey());
    }

    public function enrollment(Request $request, OfflineRecoveryService $recovery): JsonResponse
    {
        return $this->json($recovery->enroll($request->user()));
    }

    /** Confirm the current citizen's live author action without changing accounts. */
    public function reauthenticate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:1024'],
        ]);
        $user = $request->user();
        $identity = $user->offlineAccountId();
        if (mb_strtolower(trim($data['email'])) !== mb_strtolower(trim($user->email))
            || ! Hash::check($data['password'], $user->password)) {
            return $this->json(['code' => 'AUTH_REQUIRED', 'message' => __('citizen.invalid_credentials')], 422);
        }

        return $this->json([
            'authenticated' => true,
            'owner' => (string) $user->id,
            'account_id' => $identity,
            'role' => 'citizen',
        ]);
    }

    /** Only normal Laravel authentication can reopen a sealed local workspace. */
    public function recoverKey(Request $request, OfflineRecoveryService $recovery): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'uuid'],
            'intended_email' => ['required', 'string', 'email', 'max:254'],
            'wrapped_key' => ['required', 'string', 'max:684'],
            'key_id' => ['sometimes', 'required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'account_id' => ['required', 'uuid'],
            'enrollment_proof' => ['sometimes', 'required', 'string', 'max:2048'],
        ]);

        return $this->json($recovery->recover($request->user(), $data));
    }

    public function sync(OfflineWorkspaceRequest $request): JsonResponse
    {
        $result = $this->workspace->sync($request->user(), $request->validated());

        return $this->json($result, $result['result'] === 'created' ? 201 : 200);
    }

    public function show(OfflineWorkspaceRequest $request, string $clientUuid): JsonResponse
    {
        return $this->json(['data' => $this->workspace->show($request->user(), $clientUuid, $request->validated())]);
    }

    public function state(OfflineWorkspaceRequest $request, string $clientUuid): JsonResponse
    {
        return $this->json(['data' => $this->workspace->state($request->user(), $clientUuid, $request->validated())]);
    }

    public function attachment(OfflineWorkspaceRequest $request, string $clientUuid, string $attachmentId): JsonResponse
    {
        try {
            $result = $this->workspace->uploadAttachment($request->user(), $clientUuid, $attachmentId, $request->validated(), $request->file('file'));
        } catch (ValidationException $exception) {
            return $this->json(['code' => 'INVALID_DATA', 'message' => __('offline.errors.INVALID_DATA'), 'errors' => $exception->errors()], 422);
        }

        return $this->json($result, $result['result'] === 'uploaded' ? 201 : 200);
    }

    public function submit(OfflineWorkspaceRequest $request, string $clientUuid): JsonResponse
    {
        try {
            $result = $this->workspace->confirmSubmission($request->user(), $clientUuid, $request->validated());
        } catch (ReportStateException $exception) {
            return $this->json([
                'code' => 'REPORTING_RESTRICTED',
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        } catch (ValidationException $exception) {
            return $this->json(['code' => 'INVALID_DATA', 'message' => __('offline.errors.INVALID_DATA'), 'errors' => $exception->errors()], 422);
        }

        return $this->json($result);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}

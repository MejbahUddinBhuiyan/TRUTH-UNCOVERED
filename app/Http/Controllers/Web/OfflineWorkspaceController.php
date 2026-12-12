<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\ReportStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\OfflineWorkspaceRequest;
use App\Services\OfflineWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OfflineWorkspaceController extends Controller
{
    public function __construct(private readonly OfflineWorkspaceService $workspace) {}

    public function context(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->json([
            'owner' => $user && ! $user->isAdmin() ? (string) $user->id : null,
            'csrf_token' => csrf_token(),
            'role' => $user ? ($user->isAdmin() ? 'admin' : 'citizen') : 'guest',
        ]);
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

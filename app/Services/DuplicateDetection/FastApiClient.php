<?php

namespace App\Services\DuplicateDetection;

use App\Exceptions\DuplicateDetection\DuplicateServiceException;
use App\Models\DuplicateReportMatch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Server-to-server client for the private FastAPI inference service.
 * Never logs request bodies and only ever throws safe error codes.
 */
class FastApiClient
{
    /**
     * @param  array<string, mixed>  $report
     * @param  list<array<string, mixed>>  $candidates
     * @return array{model_name: string, model_version: string, scoring_version: string, matches: list<array<string, mixed>>}
     */
    public function detect(array $report, array $candidates): array
    {
        $cfg = config('duplicate_detection.service');

        if (empty($cfg['key'])) {
            throw new DuplicateServiceException(DuplicateServiceException::AUTH);
        }

        try {
            $response = Http::withHeaders(['X-Internal-Key' => $cfg['key']])
                ->acceptJson()
                ->asJson()
                ->connectTimeout($cfg['connect_timeout'])
                ->timeout($cfg['timeout'])
                ->retry(
                    $cfg['retries'] + 1,
                    $cfg['retry_sleep_ms'],
                    fn (Throwable $e): bool => $e instanceof ConnectionException
                        || ($e instanceof RequestException && $e->response->serverError()),
                    throw: false,
                )
                ->post($cfg['url'].'/api/v1/duplicates/detect', [
                    'report' => $report,
                    'candidates' => $candidates,
                ]);
        } catch (ConnectionException $e) {
            throw new DuplicateServiceException(DuplicateServiceException::UNAVAILABLE, $e);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new DuplicateServiceException(DuplicateServiceException::AUTH);
        }

        if ($response->status() === 422) {
            throw new DuplicateServiceException(DuplicateServiceException::REJECTED);
        }

        if ($response->serverError()) {
            throw new DuplicateServiceException(DuplicateServiceException::UNAVAILABLE);
        }

        if (! $response->successful()) {
            throw new DuplicateServiceException(DuplicateServiceException::UNKNOWN);
        }

        return $this->validated($response->json());
    }

    /**
     * Reject anything that does not match the documented contract before it
     * can reach MySQL.
     *
     * @return array{model_name: string, model_version: string, scoring_version: string, matches: list<array<string, mixed>>}
     */
    private function validated(mixed $payload): array
    {
        if (! is_array($payload)) {
            throw new DuplicateServiceException(DuplicateServiceException::BAD_RESPONSE);
        }

        $score = ['required', 'numeric', 'between:0,1'];

        $validator = Validator::make($payload, [
            'model_name' => ['required', 'string', 'max:120'],
            'model_version' => ['required', 'string', 'max:120'],
            'scoring_version' => ['required', 'string', 'max:40'],
            'matches' => ['present', 'array'],
            'matches.*.candidate_id' => ['required', 'integer', 'min:1'],
            'matches.*.text_similarity' => $score,
            'matches.*.location_similarity' => ['nullable', 'numeric', 'between:0,1'],
            'matches.*.distance_km' => ['nullable', 'numeric', 'min:0', 'max:20000'],
            'matches.*.time_similarity' => ['nullable', 'numeric', 'between:0,1'],
            'matches.*.overall_similarity' => $score,
            'matches.*.reason_codes' => ['present', 'array'],
            'matches.*.reason_codes.*' => ['string', 'in:'.implode(',', DuplicateReportMatch::REASON_CODES)],
            'matches.*.review_recommended' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            throw new DuplicateServiceException(DuplicateServiceException::BAD_RESPONSE);
        }

        return $validator->validated();
    }
}

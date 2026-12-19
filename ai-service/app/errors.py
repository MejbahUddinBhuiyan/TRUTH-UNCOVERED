class AiServiceError(Exception):
    code = "INTERNAL_ERROR"
    http_status = 500


class ModelNotReady(AiServiceError):
    code = "MODEL_NOT_READY"
    http_status = 503


class ModelInferenceError(AiServiceError):
    code = "MODEL_ERROR"
    http_status = 503


class ScoringError(AiServiceError):
    code = "SCORING_ERROR"
    http_status = 500


class TooManyCandidates(AiServiceError):
    code = "CANDIDATE_LIMIT_EXCEEDED"
    http_status = 413

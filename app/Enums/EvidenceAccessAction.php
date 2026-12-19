<?php

namespace App\Enums;

/**
 * Chain-of-custody events written to evidence_access_logs.
 */
enum EvidenceAccessAction: string
{
    case Uploaded = 'uploaded';
    case Previewed = 'previewed';
    case Downloaded = 'downloaded';
    case Deleted = 'deleted';
    case IntegrityChecked = 'integrity_checked';

    public function label(): string
    {
        return __('evidence.actions_log.'.$this->value);
    }
}

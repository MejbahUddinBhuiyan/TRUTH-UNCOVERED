<?php

namespace App\Enums;

enum FlagReason: string
{
    case SuspectedFalseInformation = 'suspected_false_information';
    case MisleadingInformation = 'misleading_information';
    case SpamOrIrrelevant = 'spam_or_irrelevant';
    case HarassmentOrAbuse = 'harassment_or_abuse';
    case HateSpeech = 'hate_speech';
    case ExposureOfPersonalInfo = 'exposure_of_personal_info';
    case InappropriateContent = 'inappropriate_content';
    case SuspectedDuplicate = 'suspected_duplicate';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isUrgent(): bool
    {
        return in_array($this->value, config('moderation.urgent_reasons', []), true);
    }

    public function label(): string
    {
        return __('moderation.reasons.'.$this->value);
    }
}

<?php

namespace App;

enum FeedbackType: string
{
    case Bug = 'bug';
    case Feedback = 'feedback';
    case RadioReport = 'radio_report';

    public function label(): string
    {
        return match ($this) {
            self::Bug => __('Bug report'),
            self::Feedback => __('Feedback'),
            self::RadioReport => __('Radio report'),
        };
    }

    /**
     * The types a player can pick on the feedback form. Radio reports come from the radio's Report button.
     *
     * @return list<self>
     */
    public static function submittable(): array
    {
        return [self::Bug, self::Feedback];
    }
}

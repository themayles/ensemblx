<?php

namespace App\Enums;

use App\Models\EnsembleTypeWord;

enum EnsembleType: string
{
    case ConcertBand = 'concert_band';
    case WindEnsemble = 'wind_ensemble';
    case SymphonicBand = 'symphonic_band';
    case JazzBand = 'jazz_band';
    case BigBand = 'big_band';
    case Orchestra = 'orchestra';
    case StringOrchestra = 'string_orchestra';
    case ChamberEnsemble = 'chamber_ensemble';
    case BrassBand = 'brass_band';
    case BrassEnsemble = 'brass_ensemble';
    case WoodwindEnsemble = 'woodwind_ensemble';
    case PercussionEnsemble = 'percussion_ensemble';
    case MarchingBand = 'marching_band';
    case ShowBand = 'show_band';
    case CoverBand = 'cover_band';
    case RockBand = 'rock_band';
    case PopBand = 'pop_band';
    case Choir = 'choir';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ConcertBand => __('Concert Band'),
            self::WindEnsemble => __('Wind Ensemble'),
            self::SymphonicBand => __('Symphonic Band'),
            self::JazzBand => __('Jazz Band'),
            self::BigBand => __('Big Band'),
            self::Orchestra => __('Orchestra'),
            self::StringOrchestra => __('String Orchestra'),
            self::ChamberEnsemble => __('Chamber Ensemble'),
            self::BrassBand => __('Brass Band'),
            self::BrassEnsemble => __('Brass Ensemble'),
            self::WoodwindEnsemble => __('Woodwind Ensemble'),
            self::PercussionEnsemble => __('Percussion Ensemble'),
            self::MarchingBand => __('Marching Band'),
            self::ShowBand => __('Show Band'),
            self::CoverBand => __('Cover Band'),
            self::RockBand => __('Rock Band'),
            self::PopBand => __('Pop Band'),
            self::Choir => __('Choir'),
            self::Other => __('Other'),
        };
    }

    /**
     * The word the app starts with for this type, before the super admin changes it.
     */
    public function defaultWord(): string
    {
        return match ($this) {
            self::ConcertBand, self::SymphonicBand, self::JazzBand, self::BigBand, self::BrassBand,
            self::MarchingBand, self::ShowBand, self::CoverBand, self::RockBand, self::PopBand => 'band',
            self::Orchestra, self::StringOrchestra => 'orchestra',
            self::Choir => 'choir',
            default => 'ensemble',
        };
    }

    /**
     * Whether the super admin can change this type's word. Other always says "ensemble".
     */
    public function hasEditableWord(): bool
    {
        return $this !== self::Other;
    }

    /**
     * The word the app uses for an ensemble of this type, such as "band" or "choir".
     */
    public function word(): string
    {
        if (! $this->hasEditableWord()) {
            return 'ensemble';
        }

        return EnsembleTypeWord::query()->where('type', $this->value)->value('word') ?? $this->defaultWord();
    }
}

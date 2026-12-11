<?php

namespace App\Enums;

/**
 * The instruments a member can say they play. Listed in the order they appear on screen.
 */
enum Instrument: string
{
    case Piccolo = 'piccolo';
    case Flute = 'flute';
    case AltoFlute = 'alto_flute';
    case Oboe = 'oboe';
    case Bassoon = 'bassoon';
    case Clarinet = 'clarinet';
    case EFlatClarinet = 'e_flat_clarinet';
    case BassClarinet = 'bass_clarinet';
    case SopranoSaxophone = 'soprano_saxophone';
    case AltoSaxophone = 'alto_saxophone';
    case TenorSaxophone = 'tenor_saxophone';
    case BaritoneSaxophone = 'baritone_saxophone';
    case BassSaxophone = 'bass_saxophone';
    case Trumpet = 'trumpet';
    case Cornet = 'cornet';
    case Flugelhorn = 'flugelhorn';
    case FrenchHorn = 'french_horn';
    case Mellophone = 'mellophone';
    case Trombone = 'trombone';
    case BassTrombone = 'bass_trombone';
    case Euphonium = 'euphonium';
    case BaritoneHorn = 'baritone_horn';
    case Tuba = 'tuba';
    case Sousaphone = 'sousaphone';
    case Drums = 'drums';
    case MalletPercussion = 'mallet_percussion';
    case Timpani = 'timpani';
    case Percussion = 'percussion';
    case Violin = 'violin';
    case Viola = 'viola';
    case Cello = 'cello';
    case DoubleBass = 'double_bass';
    case Harp = 'harp';
    case Piano = 'piano';
    case Keyboard = 'keyboard';
    case Organ = 'organ';
    case GuitarLead = 'guitar_lead';
    case GuitarRhythm = 'guitar_rhythm';
    case BassGuitar = 'bass_guitar';
    case Banjo = 'banjo';
    case Mandolin = 'mandolin';
    case Ukulele = 'ukulele';
    case Accordion = 'accordion';
    case Harpsichord = 'harpsichord';
    case Recorder = 'recorder';
    case Harmonica = 'harmonica';
    case VoiceVocals = 'voice_vocals';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Piccolo => __('Piccolo'),
            self::Flute => __('Flute'),
            self::AltoFlute => __('Alto Flute'),
            self::Oboe => __('Oboe'),
            self::Bassoon => __('Bassoon'),
            self::Clarinet => __('Clarinet'),
            self::EFlatClarinet => __('E♭ Clarinet'),
            self::BassClarinet => __('Bass Clarinet'),
            self::SopranoSaxophone => __('Soprano Saxophone'),
            self::AltoSaxophone => __('Alto Saxophone'),
            self::TenorSaxophone => __('Tenor Saxophone'),
            self::BaritoneSaxophone => __('Baritone Saxophone'),
            self::BassSaxophone => __('Bass Saxophone'),
            self::Trumpet => __('Trumpet'),
            self::Cornet => __('Cornet'),
            self::Flugelhorn => __('Flugelhorn'),
            self::FrenchHorn => __('French Horn'),
            self::Mellophone => __('Mellophone'),
            self::Trombone => __('Trombone'),
            self::BassTrombone => __('Bass Trombone'),
            self::Euphonium => __('Euphonium'),
            self::BaritoneHorn => __('Baritone Horn'),
            self::Tuba => __('Tuba'),
            self::Sousaphone => __('Sousaphone'),
            self::Drums => __('Drums'),
            self::MalletPercussion => __('Mallet Percussion'),
            self::Timpani => __('Timpani'),
            self::Percussion => __('Percussion'),
            self::Violin => __('Violin'),
            self::Viola => __('Viola'),
            self::Cello => __('Cello'),
            self::DoubleBass => __('Double Bass'),
            self::Harp => __('Harp'),
            self::Piano => __('Piano'),
            self::Keyboard => __('Keyboard'),
            self::Organ => __('Organ'),
            self::GuitarLead => __('Guitar (Lead)'),
            self::GuitarRhythm => __('Guitar (Rhythm)'),
            self::BassGuitar => __('Bass Guitar'),
            self::Banjo => __('Banjo'),
            self::Mandolin => __('Mandolin'),
            self::Ukulele => __('Ukulele'),
            self::Accordion => __('Accordion'),
            self::Harpsichord => __('Harpsichord'),
            self::Recorder => __('Recorder'),
            self::Harmonica => __('Harmonica'),
            self::VoiceVocals => __('Voice / Vocals'),
            self::Other => __('Other'),
        };
    }
}
